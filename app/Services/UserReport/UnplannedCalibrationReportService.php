<?php
namespace App\Services\UserReport;

use App\Helpers\ResponseHelper;
use App\Helpers\PdfHelper;
use App\Models\Department;
use App\Models\ProcessRecord;
use App\Models\RecordActivityHistory;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class UnplannedCalibrationReportService
{
    /* Generate unplanned calibration planner report */
    public static function generateReport($id)
    {
        try {
            $record = ProcessRecord::with([
                'process',
                'stage',
                'department',
                'initiator',
                'gridRecords'
            ])->findOrFail($id);

            /* Prepare process fields */
            $processData = self::normalizeData($record->process_data);
            $processFields = [];

            foreach ($processData as $field) {
                if (!is_array($field) || empty($field['key'])) {
                    continue;
                }
                $key = $field['key'];
                $processFields[$key] = [
                    'key' => $key,
                    'label' => $field['label'] ?? self::formatFieldLabel($key),
                    'value' => $field['value'] ?? null,
                ];
            }

            /* Prepare record attachments */
            $recordAttachments = self::normalizeData($record->attachments);

            foreach ($processFields as $key => &$field) {
                if (str_contains(strtolower($key), 'attachment')) {
                    $attachments = self::getAttachmentsByField($recordAttachments, $key);
                    $field['value'] = !empty($attachments) ? $attachments : ($field['value'] ?? []);
                }
            }
            unset($field);

            /* Resolve selected departments */
            foreach (['master_department', 'user_dept_selected_department'] as $key) {
                $departmentId = self::getProcessFieldValue($processFields, $key);
                if (is_numeric($departmentId)) {
                    $processFields[$key]['value'] = \App\Support\RequestCache::remember('report.department_model.' . $departmentId, fn() => Department::find($departmentId))?->name ?? $departmentId;
                }
            }

            /* Prepare document information */
            $recordNumber = self::getProcessFieldValue($processFields, 'recordNumber');
            $documentNumber = self::getProcessFieldValue($processFields, 'documentNumber');
            $documentType = self::getProcessFieldValue($processFields, 'documentType');
            $siteLocationCode = self::getProcessFieldValue($processFields, 'siteLocationCode');
            $initiationDate = self::getProcessFieldValue($processFields, 'dateOfInitiation') ?? $record->initiation_date;

            /* Prepare general information */
            $generalFields = self::prepareReportFields([
                [
                    'key' => 'recordNumber',
                    'label' => 'Record Number',
                    'value' => $recordNumber,
                ],
                [
                    'key' => 'process',
                    'label' => 'Process',
                    'value' => $record->process?->name,
                ],
                [
                    'key' => 'initiator',
                    'label' => 'Initiator',
                    'value' => self::getProcessFieldValue($processFields, 'initiator') ?? $record->initiator?->name,
                ],
                [
                    'key' => 'dateOfInitiation',
                    'label' => 'Date of Initiation',
                    'value' => self::formatReportDate($initiationDate, 'd/m/Y H:i:s'),
                ],
                [
                    'key' => 'short_description',
                    'label' => 'Short Description',
                    'value' => self::getProcessFieldValue($processFields, 'short_description') ?? $record->short_description,
                ],
            ]);

            /* Prepare calibration information */
            $calibrationFields = self::prepareReportFields(
                self::getFieldsByKeys($processFields, [
                    'year',
                    'block',
                    'area',
                    'instrumentType',
                    'master_department',
                ])
            );

            /* Prepare comments and attachments */
            $commentsFields = self::prepareReportFields(
                self::getFieldsByKeys($processFields, [
                    'comment',
                    'attachment',
                ])
            );

            /* Prepare review information */
            $hodReviewFields = self::prepareReportFields(
                self::getFieldsByKeys($processFields, [
                    'hod_review_comments',
                    'hod_review_attachment',
                ])
            );

            $userDepartmentFields = self::prepareReportFields(
                self::getFieldsByKeys($processFields, [
                    'user_dept_selected_department',
                    'user_dept_review_comments',
                    'user_dept_review_attachment',
                ])
            );

            $qaReviewFields = self::prepareReportFields(
                self::getFieldsByKeys($processFields, [
                    'qa_review_comments',
                    'qa_review_attachment',
                ])
            );

            $cancellationFields = self::prepareReportFields(
                self::getFieldsByKeys($processFields, [
                    'cancellation_remark',
                    'cancellation_attachment',
                ])
            );

            /* Define calibration planner columns */
            $gridColumns = [
                'equipmentInstrumentName' => 'Instrument Name',
                'equipmentInstrumentId' => 'Instrument ID No.',
                'make' => 'Make',
                'model' => 'Sr. No. / Model No.',
                'location' => 'Location',
                'leastCount' => 'Least Count',
                'accuracy' => 'Accuracy',
                'instrumentrange' => 'Instrument Range',
                'operatingrange' => 'Operating Range',
                'calibrationTestPoints' => 'Calibration Test Points',
                'category' => 'Category',
                'plannedDate' => 'Planned Date',
                'calibrationDoneDate' => 'Calibration Done Date',
                'remark' => 'Remarks',
            ];

            /* Prepare calibration planner grid */
            $gridRecords = [];
            $dateColumns = [
                'plannedDate',
                'calibrationDoneDate',
            ];

            foreach ($record->gridRecords ?? [] as $gridRecord) {
                $gridData = self::normalizeData($gridRecord->grid_data);

                if (isset($gridData['rows']) && is_array($gridData['rows'])) {
                    $gridData = $gridData['rows'];
                }

                foreach ($gridData as $row) {
                    if (!is_array($row)) {
                        continue;
                    }

                    $fields = [];

                    foreach ($gridColumns as $key => $label) {
                        $value = self::getGridFieldValue($row, $key);

                        if (in_array($key, $dateColumns, true)) {
                            $value = self::formatReportDate($value, 'd/m/Y');
                        }

                        $fields[$key] = [
                            'key' => $key,
                            'label' => $label,
                            'value' => $value !== null && $value !== '' ? $value : '-',
                        ];
                    }

                    $gridRecords[] = $fields;
                }
            }

            /* Prepare electronic signature history */
            $esignHistory = RecordActivityHistory::with([
                'performedBy:id,username',
                'activity:id,name',
                'stage:id,name',
                'targetStage:id,name',
            ])
                ->where('process_record_id', $record->id)
                ->orderBy('performed_at')
                ->get()
                ->map(fn($item) => [
                    'user_name' => $item->performedBy?->username ?? '-',
                    'activity_name' => $item->activity?->name ?? '-',
                    'performed_at' => $item->performed_at
                        ? Carbon::parse($item->performed_at)->format('d-m-Y H:i:s')
                        : '-',
                ])
                ->toArray();

            /* Prepare report sections */
            $tabs = [
                [
                    'tab_title' => 'General Information',
                    'sections' => [
                        [
                            'title' => 'General Information',
                            'fields' => $generalFields,
                        ],
                        [
                            'title' => 'Unplanned Calibration Information',
                            'fields' => $calibrationFields,
                        ],
                    ],
                ],
            ];

            /* Include completed review sections */
            $reviewSections = [
                'HOD / Designee Review' => $hodReviewFields,
                'User Department Review' => $userDepartmentFields,
                'QA Approval Review' => $qaReviewFields,
                'Cancellation Details' => $cancellationFields,
            ];

            foreach ($reviewSections as $title => $fields) {
                if (!self::hasReportValues($fields)) {
                    continue;
                }

                $tabs[] = [
                    'tab_title' => $title,
                    'sections' => [
                        [
                            'title' => $title,
                            'fields' => $fields,
                        ],
                    ],
                ];
            }

            /* Prepare report data */
            $data = [
                'header' => [
                    'company_name' => 'SHILPA MEDICARE LIMITED',
                    'report_title' => $record->process?->name ?? 'Unplanned Calibration Planner',
                    'document_number' => $documentNumber ?? '-',
                    'document_type' => $documentType ?? '-',
                ],
                'record' => [
                    'record_id' => $record->id,
                    'document_number' => $documentNumber,
                    'document_type' => $documentType,
                    'record_number' => $recordNumber,
                    'site_location_code' => $siteLocationCode,
                    'process' => $record->process?->name,
                    'stage' => $record->stage?->name,
                    'department' => $record->department?->name,
                    'initiator' => $record->initiator?->name,
                    'short_description' => $record->short_description,
                    'initiation_date' => self::formatReportDate($initiationDate, 'd-M-Y H:i:s'),
                ],
                'tabs' => $tabs,
                'grid_columns' => $gridColumns,
                'grid_records' => $gridRecords,
                'comments_fields' => $commentsFields,
                'esign_history' => $esignHistory,
                'footer' => [
                    'generated_by' => auth()->user()?->name ?? '-',
                    'generated_at' => now()->format('d-m-Y H:i:s'),
                ],
            ];

            /* Generate report using the common PDF helper */
            return PdfHelper::generate(
                'Reports.User.UnplannedCalibrationReport',
                $data,
                'calibration-planner-' . $record->id . '.pdf',
                [
                    'recordNumber' => $recordNumber ?? $record->id,
                    'reportTitle' => $record->department?->name ?? '',
                    'heading' => $data['header']['report_title'] ?? '',
                    'orientation' => 'landscape',
                    'master' => false,
                ],
                static function () use ($data, $record) {
                    $pdf = Pdf::loadView('Reports.User.UnplannedCalibrationReport', $data);
                    $pdf->setPaper('a4', 'landscape');
                    return $pdf->stream('calibration-planner-' . $record->id . '.pdf');
                }
            );
        } catch (\Throwable $e) {
            report($e);
            return ResponseHelper::error('Failed to generate process report.', 500);
        }
    }

    /* Normalize JSON data */
    private static function normalizeData($data)
    {
        if (is_string($data)) {
            $data = json_decode($data, true);
        }

        if ($data instanceof \Illuminate\Support\Collection) {
            $data = $data->toArray();
        }

        return is_array($data) ? $data : [];
    }

    /* Get attachments by field */
    private static function getAttachmentsByField($attachments, $attachmentField)
    {
        $result = [];

        foreach ($attachments as $attachment) {
            if (!is_array($attachment)) {
                continue;
            }

            if (($attachment['attachment_field'] ?? null) !== $attachmentField) {
                continue;
            }

            $result[] = [
                'attachment_field' => $attachmentField,
                'name' => $attachment['name'] ?? $attachment['file_name'] ?? 'Attachment',
                'file_name' => $attachment['file_name'] ?? null,
                'path' => $attachment['path'] ?? null,
                'url' => $attachment['url'] ?? null,
                'mime_type' => $attachment['mime_type'] ?? null,
                'size' => $attachment['size'] ?? null,
            ];
        }

        return $result;
    }

    /* Get process field value */
    private static function getProcessFieldValue($fields, $key)
    {
        return $fields[$key]['value'] ?? null;
    }

    /* Get grid field value */
    private static function getGridFieldValue($row, $key)
    {
        $value = $row[$key] ?? null;

        while (is_array($value) && array_key_exists('value', $value)) {
            $value = $value['value'];
        }

        if (is_array($value)) {
            return $value['name'] ?? (!empty($value)
                ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null);
        }

        return $value;
    }

    /* Get fields by keys */
    private static function getFieldsByKeys($fields, array $keys)
    {
        $result = [];

        foreach ($keys as $key) {
            if (isset($fields[$key])) {
                $result[] = $fields[$key];
            }
        }

        return $result;
    }

    /* Prepare report fields */
    private static function prepareReportFields($fields)
    {
        $result = [];

        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }

            $key = $field['key'] ?? '';
            $value = $field['value'] ?? null;

            if (str_contains(strtolower($key), 'attachment')) {
                $value = is_array($value) && !empty($value) ? $value : '-';
            } elseif (is_array($value)) {
                $value = $value['name'] ?? (!empty($value)
                    ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : '-');
            }

            if ($value === null || $value === '') {
                $value = '-';
            }

            $result[] = [
                'key' => $key,
                'label' => $field['label'] ?? '-',
                'value' => $value,
            ];
        }

        return $result;
    }

    /* Check whether report section contains values */
    private static function hasReportValues($fields)
    {
        foreach ($fields as $field) {
            $value = $field['value'] ?? null;

            if ($value !== null && $value !== '' && $value !== '-' && $value !== []) {
                return true;
            }
        }

        return false;
    }

    /* Format report dates */
    private static function formatReportDate($date, $format = 'd/m/Y')
    {
        if ($date === null || $date === '') {
            return null;
        }

        if ($date instanceof \DateTimeInterface) {
            return $date->format($format);
        }

        $date = trim((string) $date);

        $formats = [
            'Y-m-d',
            'Y-m-d H:i:s',
            'd/m/Y',
            'd/m/Y H:i:s',
            'd-m-Y',
            'd-m-Y H:i:s',
            'd-M-Y',
            'd-M-Y H:i:s',
        ];

        foreach ($formats as $inputFormat) {
            try {
                $parsedDate = Carbon::createFromFormat('!' . $inputFormat, $date);

                if ($parsedDate && $parsedDate->format($inputFormat) === $date) {
                    return $parsedDate->format($format);
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        try {
            return Carbon::parse($date)->format($format);
        } catch (\Throwable $e) {
            return $date;
        }
    }

    /* Format field label */
    private static function formatFieldLabel($key)
    {
        $key = str_replace(['_', '-'], ' ', (string) $key);
        $key = preg_replace('/([a-z])([A-Z])/', '$1 $2', $key);
        return ucwords(strtolower(trim($key)));
    }
}