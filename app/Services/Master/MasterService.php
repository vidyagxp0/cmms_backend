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
                'attachments' => 'required|array|min:1',
                'attachments.*' => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx|max:20480'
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

            /* upload new attachments */
            self::storeUploadedFiles(
                $files,
                'instrument_attachment',
                $request->type,
                $newAttachments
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

            Log::error('Master attachment upload failed', [
                'type' => $request->type,
                'id' => $request->id,
                'error' => $e->getMessage()
            ]);

            return ResponseHelper::error(
                'Failed to upload attachments.',
                500
            );
        }

        return ResponseHelper::success([
            'id' => $request->id,
            'type' => $request->type,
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
                'attachments.*' => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx|max:20480'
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
            if ((bool) $record->status === $request->boolean('status')) {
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
                    'status' => $request->boolean('status'),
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

            Log::error('Master status update failed', [
                'type' => $request->type,
                'id' => $request->id,
                'error' => $e->getMessage()
            ]);

            return ResponseHelper::error(
                'Failed to update status.',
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
        array &$newAttachments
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
}