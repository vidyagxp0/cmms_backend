<?php

namespace App\Services\Master;

use App\Helpers\ResponseHelper;
use App\Helpers\UserAuditHelper;
use App\Models\InstrumentMaster;
use App\Models\EquipmentMaster;
use App\Models\FieldInstrumentMaster;
use App\Models\SpareInstrumentMaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class MasterService
{
    private const UPLOAD_DIRECTORY = 'uploads/masterAttachment';

    private const ATTACHMENT_FIELD_NAMES = [
        'attachment' => 'Attachment',
        'instrument_attachment' => 'Instrument Attachment',
        'hod_review_attachment' => 'HOD / Designee Review Attachment',
        'qa_review_attachment' => 'QA Review Attachment',
        'user_dept_review_attachment' => 'User Department Review Attachment',
        'certificate_attachment' => 'Certificate Attachment',
        'status_attachment' => 'Status Attachment',
        'cancellation_attachment' => 'Cancellation Attachment'
    ];

    private const TABLES = [
        'instrument_masters',
        'equipment_masters',
        'field_instrument_masters',
        'spare_instrument_masters'
    ];

    private const MODELS = [
        'instrument_masters' => InstrumentMaster::class,
        'equipment_masters' => EquipmentMaster::class,
        'field_instrument_masters' => FieldInstrumentMaster::class,
        'spare_instrument_masters' => SpareInstrumentMaster::class
    ];

    private const MODULES = [
        'instrument_masters' => 'Instrument Master',
        'equipment_masters' => 'Equipment Master',
        'field_instrument_masters' => 'Field Instrument Master',
        'spare_instrument_masters' => 'Spare Instrument Master'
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
                'Type' => 'sometimes|required|in:single-file,multiple-file',
                'attachments' => 'required|array|min:1',
                'attachments.*' => 'required|file|mimes:pdf,doc,docx|max:20480'
            ]
        );

        if ($validator->fails()) {
            return ResponseHelper::error($validator->errors()->first(), 422);
        }

        $type = $request->input('type');
        $id = $request->input('id');
        $fieldKey = $request->input('field_key');
        $attachmentType = $request->input('Type', 'multiple-file');

        if ($attachmentType === 'single-file' && count($files) !== 1) {
            return ResponseHelper::error('Only one attachment is allowed.', 422);
        }

        $newAttachments = [];
        $oldAttachmentsToDelete = [];

        try {
            DB::beginTransaction();

            /* fetch master record */
            $record = DB::table($type)
                ->where('id', $id)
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

            /* handle single-file replacement */
            if ($attachmentType === 'single-file') {
                $oldAttachmentsToDelete = array_values(array_filter(
                    $existingAttachments,
                    fn($attachment) => is_array($attachment)
                        && ($attachment['field_key'] ?? null) === $fieldKey
                ));

                $existingAttachments = array_values(array_filter(
                    $existingAttachments,
                    fn($attachment) => !(
                        is_array($attachment)
                        && ($attachment['field_key'] ?? null) === $fieldKey
                    )
                ));
            }

            /* store new attachments */
            self::storeUploadedFiles(
                $files,
                'instrument_attachment',
                $type,
                $newAttachments,
                $fieldKey
            );

            $allAttachments = array_merge(
                $existingAttachments,
                $newAttachments
            );

            /* update master attachments */
            DB::table($type)
                ->where('id', $id)
                ->update([
                    'instrument_attachment' => json_encode(
                        $allAttachments,
                        JSON_THROW_ON_ERROR
                    ),
                    'updated_at' => now()
                ]);

            /* log attachment audit */
            if (!empty($oldAttachmentsToDelete)) {
                self::logAudit(
                    $type,
                    'Updated',
                    'Attachment replaced successfully.',
                    $id,
                    [
                        'instrument_attachment' => self::formatAuditAttachments(
                            $oldAttachmentsToDelete
                        )
                    ],
                    [
                        'instrument_attachment' => self::formatAuditAttachments(
                            $newAttachments
                        )
                    ]
                );
            } else {
                self::logAudit(
                    $type,
                    'Created',
                    '-',
                    $id,
                    null,
                    [
                        'instrument_attachment' => self::formatAuditAttachments(
                            $newAttachments
                        )
                    ]
                );
            }

            DB::commit();

        } catch (\Throwable $e) {
            DB::rollBack();

            self::deleteUploadedFiles($newAttachments);

            Log::error('Master attachment upload failed', [
                'type' => $type,
                'id' => $id,
                'error' => $e->getMessage()
            ]);

            return ResponseHelper::error(
                'Failed to upload attachments.',
                500
            );
        }

        /* delete replaced files */
        try {
            self::deletePhysicalAttachments(
                $oldAttachmentsToDelete,
                $type
            );
        } catch (\Throwable $e) {
            Log::error('Replaced file deletion failed', [
                'type' => $type,
                'id' => $id,
                'error' => $e->getMessage()
            ]);

            return ResponseHelper::error(
                'Attachments replaced, but old file deletion failed.',
                500
            );
        }

        return ResponseHelper::success([
            'id' => $id,
            'type' => $type,
            'field_key' => $fieldKey,
            'attachments' => $allAttachments,
            'new_attachments' => $newAttachments
        ], 'Attachments uploaded successfully.');
    }

    /* update master status */
    public static function updateMasterStatus(Request $request)
    {
        /* normalize boolean status */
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
                'attachments.*' => 'required|file|max:20480'
            ]
        );

        if ($validator->fails()) {
            return ResponseHelper::error($validator->errors()->first(), 422);
        }

        $type = $request->input('type');
        $id = $request->input('id');
        $status = $request->boolean('status');
        $statusRemark = $request->input('status_remark');
        $newAttachments = [];

        try {
            DB::beginTransaction();

            /* fetch master record */
            $record = DB::table($type)
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if (!$record) {
                DB::rollBack();
                return ResponseHelper::error('Record not found.', 404);
            }

            /* validate status change */
            if ((bool) $record->disabled_status === $status) {
                DB::rollBack();
                return ResponseHelper::error(
                    'Master already has the requested status.',
                    422
                );
            }

            /* capture previous values */
            $oldStatus = (bool) $record->disabled_status;
            $oldRemark = $record->status_remark;

            /* decode status attachments */
            $existingAttachments = self::decodeAttachments(
                $record->status_attachment
            );

            /* upload status attachments */
            if (!empty($files)) {
                self::storeUploadedFiles(
                    $files,
                    'status_attachment',
                    $type,
                    $newAttachments
                );
            }

            $allAttachments = array_merge(
                $existingAttachments,
                $newAttachments
            );

            /* update status details */
            DB::table($type)
                ->where('id', $id)
                ->update([
                    'disabled_status' => $status,
                    'status_remark' => $statusRemark,
                    'status_attachment' => json_encode(
                        $allAttachments,
                        JSON_THROW_ON_ERROR
                    ),
                    'updated_at' => now()
                ]);

            /* prepare audit values */
            $oldValues = [
                'disabled_status' => $oldStatus ? 'Disabled' : 'Enabled'
            ];

            $newValues = [
                'disabled_status' => $status ? 'Disabled' : 'Enabled'
            ];

            /* capture remark changes */
            if ($oldRemark !== $statusRemark) {
                $oldValues['status_remark'] = $oldRemark;
                $newValues['status_remark'] = $statusRemark;
            }

            /* log status audit */
            self::logAudit(
                $type,
                'Updated',
                $status
                ? 'Master disabled successfully.'
                : 'Master enabled successfully.',
                $id,
                $oldValues,
                $newValues
            );

            /* log status attachments */
            if (!empty($newAttachments)) {
                self::logAudit(
                    $type,
                    'Created',
                    '-',
                    $id,
                    null,
                    [
                        'status_attachment' => self::formatAuditAttachments(
                            $newAttachments
                        )
                    ]
                );
            }

            DB::commit();

        } catch (\Throwable $e) {
            DB::rollBack();

            self::deleteUploadedFiles($newAttachments);

            Log::error('Master status update failed', [
                'type' => $type,
                'id' => $id,
                'error' => $e->getMessage()
            ]);

            return ResponseHelper::error(
                'Failed to update status.',
                500
            );
        }

        return ResponseHelper::success([
            'id' => $id,
            'type' => $type,
            'status' => $status,
            'status_remark' => $statusRemark,
            'status_attachment' => $allAttachments
        ], 'Status updated successfully.');
    }

    /* delete master attachment */
    public static function deleteAttachment(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|in:' . implode(',', self::TABLES),
            'id' => 'required|integer',
            'field_key' => 'required|string|max:255',
            'file_name' => 'required|string|max:255'
        ]);

        if ($validator->fails()) {
            return ResponseHelper::error($validator->errors()->first(), 422);
        }

        $type = $request->input('type');
        $id = $request->input('id');
        $fieldKey = $request->input('field_key');
        $fileName = $request->input('file_name');

        /* identify certificate attachment */
        $isCertificate = $fieldKey === 'certificate_attachment';

        if ($isCertificate && $type !== 'instrument_masters') {
            return ResponseHelper::error(
                'Certificate attachments are only available for instrument masters.',
                422
            );
        }

        /* resolve attachment column */
        $column = match ($fieldKey) {
            'certificate_attachment' => 'certificate_attachment',
            'status_attachment' => 'status_attachment',
            default => 'instrument_attachment'
        };

        try {
            DB::beginTransaction();

            /* fetch master record */
            $record = DB::table($type)
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if (!$record) {
                DB::rollBack();
                return ResponseHelper::error('Record not found.', 404);
            }

            /* decode existing attachments */
            $existingAttachments = self::decodeAttachments(
                $record->{$column}
            );

            /* match attachment fields */
            $matchesAttachment = function ($attachment) use ($fieldKey, $fileName, $column) {
                if (!is_array($attachment)) {
                    return false;
                }

                $storedFieldKey = $column === 'certificate_attachment'
                    ? ($attachment['attachment_field'] ?? null)
                    : ($attachment['field_key'] ?? $attachment['attachment_field'] ?? null);

                return $storedFieldKey === $fieldKey
                    && ($attachment['file_name'] ?? null) === $fileName;
            };

            /* find matching attachments */
            $attachmentsToDelete = array_values(array_filter(
                $existingAttachments,
                $matchesAttachment
            ));

            if (empty($attachmentsToDelete)) {
                DB::rollBack();
                return ResponseHelper::error('Attachment not found.', 404);
            }

            /* retain remaining attachments */
            $remainingAttachments = array_values(array_filter(
                $existingAttachments,
                fn($attachment) => !$matchesAttachment($attachment)
            ));

            /* update attachment column */
            DB::table($type)
                ->where('id', $id)
                ->update([
                    $column => json_encode(
                        $remainingAttachments,
                        JSON_THROW_ON_ERROR
                    ),
                    'updated_at' => now()
                ]);

            /* resolve audit description */
            $description = match ($column) {
                'certificate_attachment' => 'Certificate attachment deleted successfully.',
                'status_attachment' => 'Status attachment deleted successfully.',
                default => '-'
            };

            /* log deletion audit */
            self::logAudit(
                $type,
                'Deleted',
                $description,
                $id,
                [
                    $column => self::formatAuditAttachments(
                        $attachmentsToDelete
                    )
                ],
                null
            );

            DB::commit();

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Master attachment deletion failed', [
                'type' => $type,
                'id' => $id,
                'field_key' => $fieldKey,
                'error' => $e->getMessage()
            ]);

            return ResponseHelper::error(
                'Failed to delete attachment.',
                500
            );
        }

        /* delete physical attachments */
        try {
            self::deletePhysicalAttachments(
                $attachmentsToDelete,
                $type,
                $isCertificate
            );

        } catch (\Throwable $e) {
            Log::error('Master file deletion failed', [
                'type' => $type,
                'id' => $id,
                'file_name' => $fileName,
                'error' => $e->getMessage()
            ]);

            return ResponseHelper::error(
                'Attachment removed from database, but physical file deletion failed.',
                500
            );
        }

        return ResponseHelper::success([
            'id' => $id,
            'type' => $type,
            'field_key' => $fieldKey,
            'deleted_file_name' => $fileName,
            'attachments' => $remainingAttachments
        ], 'Attachment deleted successfully.');
    }

    /* log master audit */
    private static function logAudit(
        string $type,
        string $action,
        string $description,
        int $id,
        ?array $oldValues,
        ?array $newValues
    ): void {
        $oldValues = self::normalizeAuditAttachments($oldValues);
        $newValues = self::normalizeAuditAttachments($newValues);

        UserAuditHelper::log(
            self::MODULES[$type],
            $action,
            $description,
            $id,
            $oldValues,
            $newValues,
            self::MODELS[$type]
        );
    }

    /* normalize attachment audit keys */
    private static function normalizeAuditAttachments(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $attachmentKeys = [
            'instrument_attachment',
            'certificate_attachment',
            'status_attachment'
        ];

        foreach ($attachmentKeys as $key) {
            if (!array_key_exists($key, $values)) {
                continue;
            }

            $values['attachments'] = array_merge(
                $values['attachments'] ?? [],
                $values[$key] ?? []
            );

            unset($values[$key]);
        }

        return $values;
    }

    /* format audit attachments */
    private static function formatAuditAttachments(array $attachments): array
    {
        return array_values(array_map(function ($attachment) {
            $field = $attachment['field_key']
                ?? $attachment['attachment_field']
                ?? 'attachment';

            return [
                'field' => self::ATTACHMENT_FIELD_NAMES[$field]
                    ?? Str::headline($field),
                'name' => $attachment['original_name']
                    ?? $attachment['name']
                    ?? $attachment['file_name']
                    ?? null,
                'url' => $attachment['file_url']
                    ?? $attachment['url']
                    ?? null
            ];
        }, array_filter($attachments, 'is_array')));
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

    /* delete physical attachments */
    private static function deletePhysicalAttachments(
        array $attachments,
        string $type,
        bool $isCertificate = false
    ): void {
        $directory = $isCertificate
            ? 'uploads/instrument-attachments'
            : self::UPLOAD_DIRECTORY . '/' . $type;

        foreach ($attachments as $attachment) {
            if (empty($attachment['file_name'])) {
                continue;
            }

            $filePath = public_path(
                $directory . '/' . basename($attachment['file_name'])
            );

            if (File::exists($filePath) && !File::delete($filePath)) {
                throw new \RuntimeException(
                    'Physical file deletion failed.'
                );
            }
        }
    }

    /* cleanup failed uploads */
    private static function deleteUploadedFiles(array $attachments): void
    {
        foreach ($attachments as $attachment) {
            if (empty($attachment['path'])) {
                continue;
            }

            try {
                $filePath = public_path($attachment['path']);

                if (File::exists($filePath) && !File::delete($filePath)) {
                    Log::error('Uploaded file cleanup failed', [
                        'path' => $attachment['path']
                    ]);
                }
            } catch (\Throwable $e) {
                Log::error('Uploaded file cleanup failed', [
                    'path' => $attachment['path'],
                    'error' => $e->getMessage()
                ]);
            }
        }
    }
}