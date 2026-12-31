<?php

namespace App\Services\User;

use App\Helpers\ResponseHelper;
use App\Helpers\UserAuditHelper;
use App\Models\Process;
use App\Models\ProcessRecord;
use Auth;
use File;
use Illuminate\Http\Request;
use Str;
use Illuminate\Support\Facades\Validator;

class ProcessRecordService
{
    private const UPLOAD_DIRECTORY = 'uploads/recordAttachment';

    /* attachment field keys mapped to their audit-friendly names */
    private const ATTACHMENT_FIELD_NAMES = [
        'attachment' => 'Attachment',
        'implementorAttachment' => 'HOD / Designee Review Attachment',
        'hod_review_attachment' => 'HOD / Designee Review Attachment',
        'user_dept_review_attachment' => 'User Department Review Attachment',
        'qa_review_attachment' => 'QA Review Attachment',
        'cancellation_attachment' => 'Cancellation Attachment',
        'qaReviewAttachment' => 'QA Review Attachment',
    ];

    /* calibration planner/addendum/unplanned */
    public static function getCalibrationPlannerRecords(Request $request)
    {
        return self::getRecordsByProcessName($request, 'Calibration Planner');
    }

    public static function getAddendumFieldInstrumentRecords(Request $request)
    {
        return self::getRecordsByProcessName($request, 'Addendum Calibration');
    }

    public static function getUnplannedCalibrationRecords(Request $request)
    {
        return self::getRecordsByProcessName($request, 'Unplanned Calibration Planner');
    }

    public static function getCalibrationManagementRecords(Request $request)
    {
        return self::getRecordsByProcessName($request, [
            'Calibration Management',
            'Addendum Calibration Management',
            'Unplanned Calibration Management'
        ]);
    }

    /* preventive planner/addendum/unplanned */
    public static function getPreventiveMaintenancePlannerRecords(Request $request)
    {
        return self::getRecordsByProcessName($request, 'Preventive Planner');
    }
    
    public static function getPrevetineAddendumRecords(Request $request)
    {
        return self::getRecordsByProcessName($request, 'Addendum Preventive');
    }

     public static function getUnplannedPreventivePlannerRecords(Request $request)
    {
        return self::getRecordsByProcessName($request, 'Unplanned Preventive Planner');
    }

    public static function getPreventiveMaintenanceRecords(Request $request)
    {
        return self::getRecordsByProcessName($request, [
            'Preventive Maintenance',
            'Addendum Preventive Maintenance',
            'Unplanned Preventive Maintenance',
        ]);
    }

    // public static function getCalibrationManagementAddendumRecords(Request $request)
    // {
    //     return self::getRecordsByProcessName($request, 'Addendum Calibration Management');
    // }

    // public static function getPrevetiveManagementAddendumRecords(Request $request)
    // {
    //     return self::getRecordsByProcessName($request, 'Addendum Preventive Management');
    // }


    // public static function getUnplannedCalibrationManagementRecords(Request $request)
    // {
    //     return self::getRecordsByProcessName($request, 'Unplanned Calibration Management');
    // }

    /* fetch paginated records for one or more processes, with search + status + child_type + date range filters */
    private static function getRecordsByProcessName(Request $request, string|array $processNames)
    {
        try {
            $processNames = (array) $processNames;
            $perPage = min(max((int) ($request->per_page ?? 10), 1), 100);

            /* Support existing date formats */
            $dateExpression = "COALESCE(
                STR_TO_DATE(initiation_date, '%d-%b-%Y %H:%i:%s'),
                STR_TO_DATE(initiation_date, '%d/%m/%Y %H:%i:%s'),
                STR_TO_DATE(initiation_date, '%Y-%m-%d %H:%i:%s')
            )";

            $records = ProcessRecord::with(['process', 'department', 'initiator', 'stage'])
                ->whereHas('process', fn($query) => $query->whereIn('name', $processNames))
                ->when($request->search, function ($query) use ($request) {
                    $search = $request->search;

                    /* Search related record fields */
                    $query->where(function ($query) use ($search) {
                        $query->where('short_description', 'like', "%{$search}%")
                            ->orWhereHas('process', fn($q) => $q->where('name', 'like', "%{$search}%"))
                            ->orWhereHas('initiator', fn($q) => $q->where('name', 'like', "%{$search}%"))
                            ->orWhereHas('department', fn($q) => $q->where('name', 'like', "%{$search}%"))
                            /* Search JSON record number */
                            ->orWhereRaw("
                                EXISTS (
                                    SELECT 1
                                    FROM JSON_TABLE(
                                        process_records.process_data,
                                        '$[*]' COLUMNS (
                                            field_key VARCHAR(255) PATH '$.key',
                                            field_value VARCHAR(255) PATH '$.value'
                                        )
                                    ) AS fields
                                    WHERE fields.field_key = 'recordNumber'
                                    AND fields.field_value LIKE ?
                                )
                            ", ["%{$search}%"]);
                    });
                })
                ->when($request->process, function ($query) use ($request) {
                    $query->whereHas('process', fn($q) => $q->where('name', $request->process));
                })
                ->when($request->status, function ($query) use ($request) {
                    $query->whereHas('stage', fn($q) => $q->where('name', $request->status));
                })
                /* Filter by child type */
                ->when($request->filled('child_type'), function ($query) use ($request) {
                    $query->whereIn('child_type', (array) $request->child_type);
                })
                /* Filter by start date */
                ->when($request->filled('start_date'), function ($query) use ($request, $dateExpression) {
                    $query->whereRaw(
                        "DATE($dateExpression) >= ?",
                        [$request->start_date]
                    );
                })
                /* Filter by end date */
                ->when($request->filled('end_date'), function ($query) use ($request, $dateExpression) {
                    $query->whereRaw(
                        "DATE($dateExpression) <= ?",
                        [$request->end_date]
                    );
                })
                ->orderBy('id', 'desc')
                ->paginate($perPage);

            return ResponseHelper::success($records, 'Process records fetched successfully.');
        } catch (\Exception $e) {
            \Log::error('getRecordsByProcessName failed', ['error' => $e->getMessage()]);
            return ResponseHelper::error('Unable to fetch process records.', 500);
        }
    }

    /* build a record number like "CP/24/003" from the process name, year, and yearly count */
    public static function getGeneratedRecordNumber($processId)
    {
        /* Generate calibration planner number */
        if ((int) $processId === 1) {
            Process::whereKey($processId)->lockForUpdate()->firstOrFail();

            $now = \Carbon\CarbonImmutable::now('Asia/Kolkata');
            $prefix = 'CP/' . $now->format('y') . '/';
            $maxSequence = 0;

            $records = ProcessRecord::where('process_id', $processId)
                ->lockForUpdate()
                ->get(['process_data']);

            foreach ($records as $record) {
                foreach ($record->process_data ?? [] as $field) {
                    if (($field['key'] ?? null) !== 'recordNumber') {
                        continue;
                    }

                    $number = (string) ($field['value'] ?? '');

                    if (str_starts_with($number, $prefix)) {
                        $sequence = substr($number, strlen($prefix));

                        if (ctype_digit($sequence)) {
                            $maxSequence = max($maxSequence, (int) $sequence);
                        }
                    }
                }
            }

            return $prefix . str_pad($maxSequence + 1, 3, '0', STR_PAD_LEFT);
        }

        /* Generate yearly planner number */
        if ((int) $processId === 7) {
            Process::whereKey($processId)->lockForUpdate()->firstOrFail();

            $now = \Carbon\CarbonImmutable::now('Asia/Kolkata');
            $start = $now->startOfYear();
            $end = $start->addYear();

            $prefix = 'PP/' . $now->format('y') . '/';
            $maxSequence = 0;

            $records = ProcessRecord::where('process_id', $processId)
                ->where('created_at', '>=', $start->utc()->toDateTimeString())
                ->where('created_at', '<', $end->utc()->toDateTimeString())
                ->select('process_data')
                ->cursor();

            foreach ($records as $record) {
                foreach ($record->process_data ?? [] as $field) {
                    if (($field['key'] ?? null) !== 'recordNumber') {
                        continue;
                    }

                    $number = (string) ($field['value'] ?? '');

                    if (str_starts_with($number, $prefix)) {
                        $sequence = substr($number, strlen($prefix));

                        if (ctype_digit($sequence)) {
                            $maxSequence = max($maxSequence, (int) $sequence);
                        }
                    }
                }
            }

            return $prefix . str_pad($maxSequence + 1, 3, '0', STR_PAD_LEFT);
        }

        $process = Process::findOrFail($processId);
        $words = explode(' ', trim($process->name));

        /* multi-word names use initials (e.g. "Calibration Planner" -> "CP"), single-word uses first 3 letters */
        if (count($words) > 1) {
            $prefix = strtoupper(implode('', array_map(fn($w) => $w !== '' ? substr($w, 0, 1) : '', $words)));
        } else {
            $prefix = strtoupper(substr($process->name, 0, 3));
        }

        $count = ProcessRecord::where('process_id', $processId)->whereYear('created_at', date('Y'))->count();
        $sequence = str_pad($count + 1, 3, '0', STR_PAD_LEFT);

        return "{$prefix}/" . date('y') . "/{$sequence}";
    }

    /* generate and return a new record number */
    public static function generateRecordNumber($processId)
    {
        try {
            return ResponseHelper::success(
                ['record_number' => self::getGeneratedRecordNumber($processId)],
                'Record number generated successfully.'
            );
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return ResponseHelper::error('Process not found.', 404);
        } catch (\Exception $e) {
            return ResponseHelper::error('Failed to generate record number.', 500);
        }
    }

    /* user permission APIs */
    public static function checkRecordPermission($id)
    {
        try {
            $user = Auth::user();
            if (!$user) return ResponseHelper::error('Unauthenticated.', 401);

            $record = ProcessRecord::with(['stage', 'process'])->findOrFail($id);
            $roles = $user->roles()->pluck('name')->toArray();

            $stageRoles = [

                /* 1 - Calibration Planner */
                1 => [
                    'Opened' => 'Initiator',
                    'Engineering HOD/Designee Review' => 'HOD/Designee',
                    'User Department Review' => 'User Department Reviewer',
                    'QA Approval' => 'QA Approver',
                ],

                /* 2 - Calibration Management */
                2 => [
                    'Opened' => 'Executor',
                    'Engineering HOD/Designee Review' => 'HOD/Designee',
                    'QA Approval' => 'QA Approver',
                ],

                /* 3 - Addendum Calibration */
                3 => [
                    'Opened' => 'Initiator',
                    'Engineering HOD/Designee Review' => 'HOD/Designee',
                    'User Department Review' => 'User Department Reviewer',
                    'QA Approval' => 'QA Approver',
                ],

                /* 4 - Addendum Calibration Management */
                4 => [
                    'Opened' => 'Executor',
                    'Engineering HOD/Designee Review' => 'HOD/Designee',
                    'QA Approval' => 'QA Approver',
                ],

                /* 5 - Unplanned Calibration Planner */
                5 => [
                    'Opened' => 'Initiator',
                ],

                /* 6 - Unplanned Calibration Management */
                6 => [
                    'Opened' => 'Executor',
                    'Engineering HOD/Designee Review' => 'HOD/Designee',
                    'QA Approval' => 'QA Approver',
                ],

                /* 7 - Preventive Planner */
                7 => [
                    'Opened' => 'Initiator',
                    'Engineering HOD/Designee Review' => 'HOD/Designee',
                    'User Department Review' => 'User Department Reviewer',
                    'QA Approval' => 'QA Approver',
                ],

                /* 8 - Preventive Maintenance */
                8 => [
                    'Opened' => 'Executor',
                    'User Department Review' => 'User Department Reviewer',
                    'Checklist Completion' => 'Executor',
                    'Engineering HOD/Designee Review' => 'HOD/Designee',
                    'Approved By QA' => 'QA Approver',
                ],

                /* 9 - Addendum Preventive */
                9 => [
                    'Opened' => 'Initiator',
                    'Engineering HOD/Designee Review' => 'HOD/Designee',
                    'User Department Review' => 'User Department Reviewer',
                    'QA Approval' => 'QA Approver',
                ],

                /* 10 - Addendum Preventive Maintenance */
                10 => [
                    'Opened' => 'Executor',
                    'User Department Review' => 'User Department Reviewer',
                    'Checklist Completion' => 'Executor',
                    'Engineering HOD/Designee Review' => 'HOD/Designee',
                    'Approved By QA' => 'QA Approver',
                ],

                /* 11 - Unplanned Preventive Planner */
                11 => [
                    'Opened' => 'Initiator',
                ],

                /* 12 - Unplanned Preventive Maintenance */
                12 => [
                    'Opened' => 'Executor',
                    'Checklist Completion' => 'Executor',
                    'Engineering HOD/Designee Review' => 'HOD/Designee',
                    'Approved By QA' => 'QA Approver',
                ],

                /* 13 - Instrument Master */
                13 => [
                    'Opened' => 'Initiator',
                    'HOD Review' => 'HOD/Designee',
                    'QA Approval' => 'QA Approver',
                ],

                /* 14 - Field Instrument Master */
                14 => [
                    'Opened' => 'Initiator',
                    'HOD Review' => 'HOD/Designee',
                    'QA Approval' => 'QA Approver',
                ],

                /* 15 - Spare Instrument Master */
                15 => [
                    'Opened' => 'Initiator',
                    'HOD Review' => 'HOD/Designee',
                    'QA Approval' => 'QA Approver',
                ],

                /* 16 - Equipment Master */
                16 => [
                    'Opened' => 'Initiator',
                    'HOD Review' => 'HOD/Designee',
                    'QA Approval' => 'QA Approver',
                ],
            ];

            $stageName = $record->stage?->name;
            $allowedRole = $stageRoles[$record->process_id][$stageName] ?? null;
            $canPerformAction = $allowedRole ? in_array($allowedRole, $roles) : false;

            $cancelRole = $stageName === 'Opened' ? $allowedRole : null;
            $canCancel = $cancelRole ? in_array($cancelRole, $roles) : false;

            return ResponseHelper::success([
                'record_id' => $record->id,
                'process' => ['id' => $record->process?->id, 'name' => $record->process?->name],
                'stage' => ['id' => $record->stage?->id, 'name' => $stageName],
                'user' => ['id' => $user->id, 'name' => $user->name, 'roles' => $roles],
                'permission' => [
                    'allowed_role' => $allowedRole,
                    'can_perform_action' => $canPerformAction,
                    'cancel_role' => $cancelRole,
                    'can_cancel' => $canCancel,
                ],
            ], 'Record permission checked successfully.');
        } catch (\Exception $e) {
            return ResponseHelper::error($e->getMessage(), 500);
        }
    }

    /* upload attachments and sync the same files into process_data */
    public static function uploadAttachments(Request $request, $recordId)
    {
        try {
            $processRecord = ProcessRecord::findOrFail($recordId);

            $attachmentField = $request->input('attachment_field');
            $type = $request->input('Type');

            if (!$attachmentField) {
                return ResponseHelper::error('Attachment field is required.', 422);
            }

            if (!in_array($type, ['single-file', 'multiple-file'])) {
                return ResponseHelper::error('Invalid attachment type.', 422);
            }

            $files = self::collectUploadedFiles($request);

            if (empty($files)) {
                return ResponseHelper::error('No attachment file was provided.', 422);
            }

            /* Validate only PDF and Word documents */
            $validator = Validator::make(
                ['attachments' => $files],
                [
                    'attachments' => 'required|array|min:1',
                    'attachments.*' => 'required|file|mimes:pdf,doc,docx|max:20480',
                ],
                [
                    'attachments.*.mimes' => 'Only PDF and Word files (DOC, DOCX) are allowed.',
                    'attachments.*.max' => 'Each attachment must not exceed 20 MB.',
                ]
            );

            if ($validator->fails()) {
                return ResponseHelper::error(
                    $validator->errors()->first(),
                    422
                );
            }

            $uploadDirectory = public_path(self::UPLOAD_DIRECTORY);

            if (!File::exists($uploadDirectory)) {
                File::makeDirectory($uploadDirectory, 0755, true);
            }

            $existingAttachments = self::decodeAttachments($processRecord->attachments);
            $oldAttachmentsToDelete = [];

            /* single-file fields replace whatever was previously stored */
            if ($type === 'single-file') {
                $oldAttachmentsToDelete = array_values(array_filter(
                    $existingAttachments,
                    fn($a) => is_array($a) && ($a['attachment_field'] ?? null) === $attachmentField
                ));

                $existingAttachments = array_values(array_filter(
                    $existingAttachments,
                    fn($a) => !(is_array($a) && ($a['attachment_field'] ?? null) === $attachmentField)
                ));
            }

            $newAttachments = self::storeUploadedFiles(
                $files,
                $attachmentField,
                $uploadDirectory
            );

            if (empty($newAttachments)) {
                return ResponseHelper::error('No valid attachment files were uploaded.', 422);
            }

            $allAttachments = array_merge($existingAttachments, $newAttachments);

            /* update process_data for the matching attachment field */
            $processData = $processRecord->process_data;

            if (is_string($processData)) {
                $decodedProcessData = json_decode($processData, true);
                $processData = is_array($decodedProcessData) ? $decodedProcessData : [];
            }

            if (!is_array($processData)) {
                $processData = [];
            }

            foreach ($processData as &$field) {
                if (($field['key'] ?? null) !== $attachmentField) {
                    continue;
                }

                $existingValue = $field['value'] ?? [];

                if (!is_array($existingValue)) {
                    $existingValue = [];
                }

                /* single-file replaces, multiple-file appends */
                $field['value'] = $type === 'single-file'
                    ? $newAttachments
                    : array_merge($existingValue, $newAttachments);

                break;
            }

            unset($field);

            $processRecord->update([
                'attachments' => $allAttachments,
                'process_data' => $processData,
            ]);

            /* existing attachment audit remains unchanged */
            if (!empty($oldAttachmentsToDelete)) {
                UserAuditHelper::log(
                    'Process Record',
                    'Deleted',
                    'Attachment deleted successfully.',
                    $processRecord->id,
                    ['attachments' => self::formatAuditAttachments($oldAttachmentsToDelete)],
                    null,
                    ProcessRecord::class
                );
            }

            if (!empty($newAttachments)) {
                UserAuditHelper::log(
                    'Process Record',
                    'Created',
                    'Attachment uploaded successfully.',
                    $processRecord->id,
                    null,
                    ['attachments' => self::formatAuditAttachments($newAttachments)],
                    ProcessRecord::class
                );
            }

            /* delete replaced physical files */
            if ($type === 'single-file') {
                foreach ($oldAttachmentsToDelete as $attachment) {
                    if (empty($attachment['file_name'])) {
                        continue;
                    }

                    $oldFilePath = $uploadDirectory . DIRECTORY_SEPARATOR . $attachment['file_name'];

                    if (File::exists($oldFilePath)) {
                        File::delete($oldFilePath);
                    }
                }
            }

            return ResponseHelper::success([
                'record_id' => $processRecord->id,
                'attachment_field' => $attachmentField,
                'type' => $type,
                'uploaded_count' => count($newAttachments),
                'total_count' => count($allAttachments),
                'attachments' => $allAttachments,
                'new_attachments' => $newAttachments,
            ], 'Attachments uploaded successfully.');

        } catch (\Exception $e) {
            return ResponseHelper::error($e->getMessage(), 500);
        }
    }

    /* gather valid uploaded files from any of the accepted input names */
    private static function collectUploadedFiles(Request $request): array
    {
        $files = [];

        foreach (['file', 'file[]', 'files', 'files[]'] as $inputName) {
            if (!$request->hasFile($inputName)) continue;

            $inputFiles = $request->file($inputName);
            $inputFiles = is_array($inputFiles) ? $inputFiles : [$inputFiles];

            foreach ($inputFiles as $file) {
                if ($file && $file->isValid()) $files[] = $file;
            }
        }

        return $files;
    }


    public static function deleteAttachment(Request $request)
    {
        try {
            $fieldKey = $request->input('field_key');
            $recordNo = $request->input('record_no');
            $fileName = $request->input('file_name');

            if (!$fieldKey || !$recordNo || !$fileName) {
                return ResponseHelper::error('field_key, record_no and file_name are required.', 422);
            }

            $processRecord = ProcessRecord::findOrFail($recordNo);

            $existingAttachments = self::decodeAttachments($processRecord->attachments);

            /* the attachment being removed: same field + same stored file name */
            $attachmentsToDelete = array_values(array_filter(
                $existingAttachments,
                fn($a) => is_array($a)
                    && ($a['attachment_field'] ?? null) === $fieldKey
                    && ($a['file_name'] ?? null) === $fileName
            ));

            if (empty($attachmentsToDelete)) {
                return ResponseHelper::error('Attachment not found.', 404);
            }

            /* keep every other attachment */
            $remainingAttachments = array_values(array_filter(
                $existingAttachments,
                fn($a) => !(
                    is_array($a)
                    && ($a['attachment_field'] ?? null) === $fieldKey
                    && ($a['file_name'] ?? null) === $fileName
                )
            ));

            /* remove the file from the matching process_data field */
            $processData = $processRecord->process_data;

            if (is_string($processData)) {
                $decodedProcessData = json_decode($processData, true);
                $processData = is_array($decodedProcessData) ? $decodedProcessData : [];
            }

            if (!is_array($processData)) {
                $processData = [];
            }

            foreach ($processData as &$field) {
                if (($field['key'] ?? null) !== $fieldKey) {
                    continue;
                }

                $fieldValue = $field['value'] ?? [];

                if (is_array($fieldValue)) {
                    $field['value'] = array_values(array_filter(
                        $fieldValue,
                        fn($a) => !(is_array($a) && ($a['file_name'] ?? null) === $fileName)
                    ));
                }

                break;
            }

            unset($field);

            $processRecord->update([
                'attachments' => $remainingAttachments,
                'process_data' => $processData,
            ]);

            /* audit: attachment deleted */
            UserAuditHelper::log(
                'Process Record',
                'Deleted',
                'Attachment deleted successfully.',
                $processRecord->id,
                ['attachments' => self::formatAuditAttachments($attachmentsToDelete)],
                null,
                ProcessRecord::class
            );

            /* delete the physical file (basename blocks path tricks like ../) */
            $filePath = public_path(self::UPLOAD_DIRECTORY) . DIRECTORY_SEPARATOR . basename($fileName);

            if (File::exists($filePath)) {
                File::delete($filePath);
            }

            return ResponseHelper::success([
                'record_id' => $processRecord->id,
                'attachment_field' => $fieldKey,
                'deleted_file_name' => $fileName,
                'total_count' => count($remainingAttachments),
                'attachments' => $remainingAttachments,
            ], 'Attachment deleted successfully.');
        } catch (\Exception $e) {
            return ResponseHelper::error($e->getMessage(), 500);
        }
    }

    /* decode a record's stored attachments column into an array */
    private static function decodeAttachments($attachments): array
    {
        if (is_string($attachments)) {
            $decoded = json_decode($attachments, true);
            $attachments = is_array($decoded) ? $decoded : [];
        }

        return is_array($attachments) ? $attachments : [];
    }

    /* move uploaded files into the upload directory and build their attachment records */
    private static function storeUploadedFiles(
        array $files,
        string $attachmentField,
        string $uploadDirectory
    ): array {
        $newAttachments = [];

        foreach ($files as $file) {

            if (!$file || !$file->isValid()) {
                continue;
            }

            /*
            * Read all file information BEFORE moving the uploaded file.
            * After move(), the temporary uploaded file path no longer exists.
            */
            $originalName = $file->getClientOriginalName();
            $extension = $file->getClientOriginalExtension();
            $mimeType = $file->getClientMimeType();
            $fileSize = $file->getSize();

            $fileName = Str::uuid()->toString()
                . ($extension ? '.' . $extension : '');

            $file->move(
                $uploadDirectory,
                $fileName
            );

            $relativePath =
                self::UPLOAD_DIRECTORY . '/' . $fileName;

            $newAttachments[] = [
                'attachment_field' => $attachmentField,
                'name' => $originalName,
                'file_name' => $fileName,
                'path' => $relativePath,
                'url' => asset($relativePath),
                'mime_type' => $mimeType,
                'size' => $fileSize,
            ];
        }

        return $newAttachments;
    }

    /* reduce attachments to [field, name, url] for audit display */
    private static function formatAuditAttachments(array $attachments): array
    {
        return array_values(array_map(function ($attachment) {
            $field = $attachment['attachment_field'] ?? null;

            return [
                'field' => self::ATTACHMENT_FIELD_NAMES[$field] ?? $field,
                'name' => $attachment['name'] ?? null,
                'url' => $attachment['url'] ?? null,
            ];
        }, array_filter($attachments, 'is_array')));
    }
}