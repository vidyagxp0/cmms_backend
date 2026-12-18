<?php

namespace App\Services\Master;

use App\Helpers\ResponseHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class MasterService
{
    private const UPLOAD_DIRECTORY = 'uploads/masterAttachment';

    private const TABLES = [
        'instrument_masters',
        'equipment_masters',
        'field_instrument_masters',
        'spare_instrument_masters'
    ];

    /* upload master attachments */
    public static function uploadAttachments(Request $request)
    {
        $files = self::collectUploadedFiles($request);

        $validator = Validator::make(
            array_merge($request->all(), ['attachments' => $files]),
            [
                'type' => 'required|in:' . implode(',', self::TABLES),
                'id' => 'required|integer',
                'field_key' => 'required|string|max:255',
                'attachments' => 'required|array|min:1',
            ]
        );

        if ($validator->fails()) {
            return ResponseHelper::error($validator->errors()->first(), 422);
        }

        $newAttachments = [];

        try {
            DB::beginTransaction();

            $record = DB::table($request->type)
                ->where('id', $request->id)
                ->lockForUpdate()
                ->first();

            if (!$record) {
                DB::rollBack();
                return ResponseHelper::error('Record not found.', 404);
            }

            /* get existing attachments */
            $existingAttachments = self::decodeAttachments(
                $record->instrument_attachment
            );

            /* upload attachments with field key */
            self::storeUploadedFiles(
                $files,
                'instrument_attachment',
                $request->type,
                $newAttachments,
                $request->input('field_key')
            );

            $allAttachments = array_merge(
                $existingAttachments,
                $newAttachments
            );

            /* update master attachments */
            DB::table($request->type)
                ->where('id', $request->id)
                ->update([
                    'instrument_attachment' => json_encode(
                        $allAttachments,
                        JSON_THROW_ON_ERROR
                    ),
                    'updated_at' => now()
                ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            self::deleteUploadedFiles($newAttachments);

            return ResponseHelper::error(
                $e->getMessage(),
                500
            );
        }

        return ResponseHelper::success([
            'id' => $request->id,
            'type' => $request->type,
            'field_key' => $request->field_key,
            'attachments' => $allAttachments,
            'new_attachments' => $newAttachments
        ], 'Attachments uploaded successfully.');
    }

    public static function updateMasterStatus(Request $request)
    {
        /* normalize status from multipart form data */
        if (in_array($request->input('status'), ['true', 'false'], true)) {
            $request->merge([
                'status' => $request->input('status') === 'true'
            ]);
        }

        $files = self::collectUploadedFiles($request);

        $validator = Validator::make(
            array_merge($request->all(), ['attachments' => $files]),
            [
                'type' => 'required|in:' . implode(',', self::TABLES),
                'id' => 'required|integer',
                'status' => 'required|boolean',
                'status_remark' => 'required|string|max:2000',
                'attachments' => 'nullable|array',
            ]
        );

        if ($validator->fails()) {
            return ResponseHelper::error($validator->errors()->first(), 422);
        }

        $newAttachments = [];

        try {
            DB::beginTransaction();

            $record = DB::table($request->type)
                ->where('id', $request->id)
                ->lockForUpdate()
                ->first();

            if (!$record) {
                DB::rollBack();
                return ResponseHelper::error('Record not found.', 404);
            }

            /* validate status change */
            if ((bool) $record->disabled_status === $request->boolean('status')) {
                DB::rollBack();
                return ResponseHelper::error(
                    'Master already has the requested status.',
                    422
                );
            }

            /* get existing status attachments */
            $existingAttachments = self::decodeAttachments(
                $record->status_attachment
            );

            /* upload status attachments */
            if (!empty($files)) {
                self::storeUploadedFiles(
                    $files,
                    'status_attachment',
                    $request->type,
                    $newAttachments
                );
            }

            $allAttachments = array_merge(
                $existingAttachments,
                $newAttachments
            );

            /* update status details */
            DB::table($request->type)
                ->where('id', $request->id)
                ->update([
                    'disabled_status' => $request->boolean('status'),
                    'status_remark' => $request->status_remark,
                    'status_attachment' => json_encode(
                        $allAttachments,
                        JSON_THROW_ON_ERROR
                    ),
                    'updated_at' => now()
                ]);

            DB::commit();

        } catch (\Throwable $e) {
            DB::rollBack();

            self::deleteUploadedFiles($newAttachments);

            return ResponseHelper::error(
                $e->getMessage(),
                500
            );
        }

        return ResponseHelper::success([
            'id' => $request->id,
            'type' => $request->type,
            'status' => $request->boolean('status'),
            'status_remark' => $request->status_remark,
            'status_attachment' => $allAttachments
        ], 'Status updated successfully.');
    }

    /* collect uploaded files */
    private static function collectUploadedFiles(Request $request): array
    {
        $files = [];

        foreach (['file', 'file[]', 'files', 'files[]'] as $inputName) {
            $inputFiles = $request->file($inputName);

            if ($inputFiles === null) {
                continue;
            }

            $inputFiles = is_array($inputFiles)
                ? $inputFiles
                : [$inputFiles];

            foreach ($inputFiles as $file) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /* decode existing attachments */
    private static function decodeAttachments($attachments): array
    {
        if (is_string($attachments)) {
            $attachments = json_decode(
                $attachments,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        }

        return is_array($attachments) ? $attachments : [];
    }

    /* store uploaded files */
    private static function storeUploadedFiles(
        array $files,
        string $attachmentField,
        string $type,
        array &$newAttachments,
        ?string $fieldKey = null
    ): void {
        $directory = self::UPLOAD_DIRECTORY . '/' . $type;

        $uploadDirectory = public_path($directory);

        File::ensureDirectoryExists($uploadDirectory, 0755, true);

        foreach ($files as $file) {
            $originalName = $file->getClientOriginalName();
            $extension = $file->guessExtension();
            $mimeType = $file->getMimeType();
            $fileSize = $file->getSize();

            $fileName = Str::uuid()->toString()
                . ($extension ? '.' . $extension : '');

            $relativePath = $directory . '/' . $fileName;

            $file->move($uploadDirectory, $fileName);

            $newAttachments[] = [
                'attachment_field' => $attachmentField,
                'field_key' => $fieldKey ?? $attachmentField,
                'name' => $originalName,
                'file_name' => $fileName,
                'path' => $relativePath,
                'url' => asset($relativePath),
                'mime_type' => $mimeType,
                'size' => $fileSize
            ];
        }
    }

    /* delete uploaded files if transaction fails */
    private static function deleteUploadedFiles(array $attachments): void
    {
        foreach ($attachments as $attachment) {
            if (!empty($attachment['path'])) {
                File::delete(public_path($attachment['path']));
            }
        }
    }

    /* master attachment delete api */
    public static function deleteAttachment(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer',
            'field_key' => 'required|string|max:255',
            'file_name' => 'required|string|max:255'
        ]);

        if ($validator->fails()) {
            return ResponseHelper::error($validator->errors()->first(), 422);
        }

        try {
            DB::beginTransaction();

            /* fetch master record */
            $record = DB::table($request->type)
                ->where('id', $request->id)
                ->lockForUpdate()
                ->first();

            if (!$record) {
                DB::rollBack();
                return ResponseHelper::error('Record not found.', 404);
            }

            /* decode existing attachments */
            $existingAttachments = self::decodeAttachments(
                $record->instrument_attachment
            );

            /* find matching attachment */
            $attachmentsToDelete = array_values(array_filter(
                $existingAttachments,
                fn($attachment) => is_array($attachment)
                    && ($attachment['field_key'] ?? null) === $request->field_key
                    && ($attachment['file_name'] ?? null) === $request->file_name
            ));

            if (empty($attachmentsToDelete)) {
                DB::rollBack();
                return ResponseHelper::error('Attachment not found.', 404);
            }

            /* retain remaining attachments */
            $remainingAttachments = array_values(array_filter(
                $existingAttachments,
                fn($attachment) => !(
                    is_array($attachment)
                    && ($attachment['field_key'] ?? null) === $request->field_key
                    && ($attachment['file_name'] ?? null) === $request->file_name
                )
            ));

            /* update master attachments */
            DB::table($request->type)
                ->where('id', $request->id)
                ->update([
                    'instrument_attachment' => json_encode(
                        $remainingAttachments,
                        JSON_THROW_ON_ERROR
                    ),
                    'updated_at' => now()
                ]);

            DB::commit();

        } catch (\Throwable $e) {
            DB::rollBack();

            return ResponseHelper::error(
                'Failed to delete attachment.',
                500
            );
        }

        /* delete physical attachment */
        try {
            foreach ($attachmentsToDelete as $attachment) {
                $filePath = public_path(
                    self::UPLOAD_DIRECTORY . '/' .
                    $request->type . '/' .
                    basename($attachment['file_name'])
                );

                if (File::exists($filePath) && !File::delete($filePath)) {
                    throw new \RuntimeException('Physical file deletion failed.');
                }
            }
        } catch (\Throwable $e) {
            return ResponseHelper::error(
                'Attachment removed from database, but physical file deletion failed.',
                500
            );
        }
        return ResponseHelper::success([
            'id' => $request->id,
            'type' => $request->type,
            'field_key' => $request->field_key,
            'deleted_file_name' => $request->file_name,
            'attachments' => $remainingAttachments
        ], 'Attachment deleted successfully.');
    }
}