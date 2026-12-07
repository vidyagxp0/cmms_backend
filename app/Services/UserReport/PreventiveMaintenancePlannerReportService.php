<?php

namespace App\Services\UserReport;

use App\Helpers\ResponseHelper;
use App\Models\ProcessRecord;
use App\Models\RecordActivityHistory;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PreventiveMaintenancePlannerReportService
{
    /* external PDF service */
    private const PDF_API_URL = 'http://23.80.83.128:3013/generate-pdf';

    /* max comment length */
    private const COMMENT_LIMIT = 150;

    /* header defaults */
    private const DEFAULT_DOCUMENT_NUMBER = '-';
    private const DEFAULT_DOCUMENT_TYPE = '-';

    /* planner months */
    private const MONTHS = [
        'Jan' => 'January',
        'Feb' => 'February',
        'Mar' => 'March',
        'Apr' => 'April',
        'May' => 'May',
        'Jun' => 'June',
        'Jul' => 'July',
        'Aug' => 'August',
        'Sep' => 'September',
        'Oct' => 'October',
        'Nov' => 'November',
        'Dec' => 'December',
    ];

    /* generate report */
    public static function generateReport($id)
    {
        /* last step reached, written to the log if something fails */
        $step = 'load record';

        try {

            $record = ProcessRecord::with(['process', 'gridRecords'])->findOrFail($id);

            $step = 'prepare report data';

            /* process data */
            $processFields = [];

            foreach (self::decodeArray($record->process_data) as $field) {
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

            /* attachments */
            $recordAttachments = self::decodeArray($record->attachments);

            foreach ($processFields as $key => &$field) {
                if (str_contains(strtolower($key), 'attachment')) {
                    $field['value'] = self::getAttachmentsByField($recordAttachments, $key);
                }
            }

            unset($field);

            /* department names */
            foreach (['master_department' => 'Department', 'user_dept_selected_department' => 'User Department'] as $deptKey => $deptLabel) {
                if (isset($processFields[$deptKey])) {
                    $processFields[$deptKey]['label'] = $deptLabel;
                    $processFields[$deptKey]['value'] = self::getDepartmentName($processFields[$deptKey]['value']);
                }
            }

            /* header values */
            $documentNumber = self::getProcessFieldValue($processFields, 'documentNumber') ?: self::DEFAULT_DOCUMENT_NUMBER;
            $documentType = self::getProcessFieldValue($processFields, 'documentType') ?: self::DEFAULT_DOCUMENT_TYPE;

            /* general information */
            $shortDescriptionKey = (
                !isset($processFields['short_description'])
                && isset($processFields['shortDescription'])
            ) ? 'shortDescription' : 'short_description';

            $generalFields = self::prepareReportFields(
                self::getFieldsByKeys($processFields, [
                    'recordNumber',
                    'siteLocationCode',
                    'initiator',
                    'dateOfInitiation',
                    'initiationDepartment',
                    'master_department',
                    $shortDescriptionKey,
                ])
            );

            /* comments and reviews, one block per department */
            $commentGroups = [];

            foreach (array_merge(
                [self::getFieldsByKeys($processFields, ['comment', 'attachment'])],
                self::getReviewGroups($processFields)
            ) as $group) {
                if (empty($group)) {
                    continue;
                }

                $commentGroups[] = self::buildRows(array_map(
                    fn ($field) => self::shortenCommentField($field),
                    self::prepareReportFields($group)
                ));
            }

            /* planner grid */
            $planner = self::preparePlannerGrid($record->gridRecords ?? []);

            $tabs = [
                [
                    'tab_title' => 'General Information',
                    'sections' => [
                        [
                            'type' => 'fields',
                            // 'title' => 'System Information',
                            'fields' => $generalFields,
                        ],
                        [
                            'type' => 'planner',
                            'title' => 'Preventive Planner Information',
                            'year' => $planner['year'],
                            'total' => $planner['total'],
                            'months' => $planner['months'],
                            'tables' => $planner['tables'],
                        ],
                        [
                            /* no heading */
                            'type' => 'review_groups',
                            'title' => null,
                            'groups' => $commentGroups,
                        ],
                    ],
                ],
            ];

            /* cancellation tab */
            $cancellationRemark = self::getProcessFieldValue($processFields, 'cancellation_remark');
            $cancellationAttachment = self::getProcessFieldValue($processFields, 'cancellation_attachment');

            if (
                !empty($cancellationRemark)
                || (is_array($cancellationAttachment) && !empty($cancellationAttachment))
            ) {
                $tabs[] = [
                    'tab_title' => 'Cancellation',
                    'sections' => [
                        [
                            'type' => 'fields',
                            'title' => 'Cancellation',
                            'fields' => self::prepareReportFields(
                                self::getFieldsByKeys($processFields, [
                                    'cancellation_remark',
                                    'cancellation_attachment',
                                ])
                            ),
                        ],
                    ],
                ];
            }

            $esignHistory = RecordActivityHistory::with([
                'performedBy:id,username',
                'activity:id,name',
                'stage:id,name',
                'targetStage:id,name',
            ])
                ->where('process_record_id', $record->id)
                ->orderBy('performed_at')
                ->get()
                ->map(fn ($item) => [
                    'user_name' => $item->performedBy?->username ?? '-',
                    'activity_name' => $item->activity?->name ?? '-',
                    'from_stage' => $item->stage?->name ?? '-',
                    'to_stage' => $item->targetStage?->name ?? '-',
                    'comment' => self::shortenText($item->comment ?: '-'),
                    'performed_at' => $item->performed_at
                        ? Carbon::parse($item->performed_at)->format('d-m-Y H:i:s')
                        : '-',
                ])
                ->toArray();

            /* report data */
            $data = [
                'header' => [
                    'company_name' => 'Shilpa Medicare Pvt Ltd',
                    'report_title' => $record->process?->name ?? 'Preventive Maintenance Planner',
                    'document_number' => $documentNumber,
                    'document_type' => $documentType,
                ],
                'tabs' => $tabs,
                'esign_history' => $esignHistory,
                'footer' => [
                    'generated_by' => auth()->user()?->name ?? 'System',
                    'generated_at' => now()->format('d-m-Y H:i:s'),
                ],
            ];

            $fileName = 'preventive-maintenance-planner-' . $record->id . '.pdf';

            $step = 'render blade view';

            /* render the report and keep it A4 landscape */
            $htmlContent = view('Reports.User.PreventiveMaintenancePlannerReport', $data)->render();
            $htmlContent = str_replace('</head>', '<style>@page { size: A4 landscape; }</style></head>', $htmlContent);

            $step = 'call PDF API';

            $department = self::getDepartmentName($processFields['initiationDepartment']['value'] ?? null)
                ?: ($record->department?->name ?? 'N/A');

            /* generate the PDF through the PDF API */
            $startedAt = microtime(true);

            try {
                $response = Http::connectTimeout(10)
                    ->timeout(600)
                    ->accept('application/pdf')
                    ->asJson()
                    ->post(self::PDF_API_URL, [
                        'htmlContent'   => $htmlContent,
                        'recordNumber'  => (string) ($processFields['recordNumber']['value'] ?? $record->id),
                        'printedBy'     => auth()->user()?->name ?? 'Unknown User',
                        'printedOn'     => now()->format('d/m/Y H:i:s'),
                        'reportTitle'   => strtoupper((string) $department),
                        'heading'       => $data['header']['report_title'],
                        'reportCompany' => 'shilpa',
                    ]);

                $isPdf = str_starts_with($response->body(), '%PDF');

                if ($response->ok() && $isPdf) {
                    $disposition = request()->has('download') ? 'attachment' : 'inline';

                    return response($response->body(), 200, [
                        'Content-Type'        => 'application/pdf',
                        'Content-Disposition' => $disposition . '; filename="' . $fileName . '"',
                        'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
                    ]);
                }
            } catch (\Throwable $e) {
            }

            $step = 'local fallback PDF';

            /* fallback when the PDF API fails: generate locally, as before */
            $pdf = Pdf::loadView('Reports.User.PreventiveMaintenancePlannerReport', $data);
            $pdf->setPaper('a4', 'landscape');
            $pdf->setOption('defaultFont', 'DejaVu Sans');

            $localPdf = $pdf->stream($fileName);

            return $localPdf;
        } catch (\Throwable $e) {
            return ResponseHelper::error(
                'Failed to generate preventive maintenance planner report: ' . $e->getMessage(),
                500
            );
        }
    }

    /* department id to name */
    private static function getDepartmentName($value)
    {
        if (is_array($value)) {
            $value = $value['name'] ?? ($value['id'] ?? null);
        }

        if ($value === null || $value === '' || !is_numeric($value)) {
            return $value;
        }

        try {
            return DB::table('departments')->where('id', $value)->value('name') ?: $value;
        } catch (\Throwable $e) {
            return $value;
        }
    }

    /* cut long text */
    private static function shortenText($text, int $limit = self::COMMENT_LIMIT): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', (string) $text));

        return mb_strlen($text) > $limit
            ? rtrim(mb_substr($text, 0, $limit - 3)) . '...'
            : $text;
    }

    /* shorten comment field */
    private static function shortenCommentField(array $field): array
    {
        if (is_string($field['label'] ?? null)) {
            $field['label'] = self::shortenText($field['label'], 80);
        }

        $isAttachment = str_contains(strtolower((string) ($field['key'] ?? '')), 'attachment');

        if (!$isAttachment && is_string($field['value'] ?? null)) {
            $field['value'] = self::shortenText($field['value']);
        }

        return $field;
    }

    /* HOD, user dept, QA review fields, one list per department */
    private static function getReviewGroups(array $fields): array
    {
        $groups = [
            'hod' => [],
            'user_department' => [],
            'qa' => [],
        ];

        $userDepartment = null;

        foreach ($fields as $key => $field) {
            if ($key === 'user_dept_selected_department') {
                $userDepartment = $field;
                continue;
            }

            $searchText = strtolower(str_replace(
                ['_', '-', '/', '\\', ' '],
                '',
                (string) $key . (string) ($field['label'] ?? '')
            ));

            if (!str_contains($searchText, 'comment') && !str_contains($searchText, 'attachment')) {
                continue;
            }

            if (str_contains($searchText, 'hod') || str_contains($searchText, 'designee')) {
                $groups['hod'][] = $field;
            } elseif (str_contains($searchText, 'userdept') || str_contains($searchText, 'userdepartment')) {
                $groups['user_department'][] = $field;
            } elseif (str_contains($searchText, 'qa')) {
                $groups['qa'][] = $field;
            }
        }

        if ($userDepartment) {
            array_unshift($groups['user_department'], $userDepartment);
        }

        return [$groups['hod'], $groups['user_department'], $groups['qa']];
    }

    /* two fields per row, department field on its own row */
    private static function buildRows(array $fields): array
    {
        $rows = [];
        $pair = [];

        foreach ($fields as $field) {
            if (($field['key'] ?? '') === 'user_dept_selected_department') {
                $rows[] = [$field];
                continue;
            }

            $pair[] = $field;

            if (count($pair) === 2) {
                $rows[] = $pair;
                $pair = [];
            }
        }

        if ($pair) {
            $rows[] = $pair;
        }

        return $rows;
    }

    /* planner grid pages */
    private static function preparePlannerGrid($gridRecords): array
    {
        $rows = [];
        $year = null;

        foreach ($gridRecords as $gridRecord) {
            foreach (self::decodeArray($gridRecord->grid_data) as $row) {
                if (!is_array($row)) {
                    continue;
                }

                /* normalize row */
                $normalized = [];

                foreach ($row as $key => $value) {
                    if (is_array($value) && isset($value['key'])) {
                        $normalized[$value['key']] = $value;
                    } else {
                        $normalized[$key] = $value;
                    }
                }

                /* month dates */
                $planned = [];
                $executed = [];
                $frequency = [];

                foreach (self::MONTHS as $monthKey => $monthName) {
                    $prefix = strtolower($monthKey);

                    $plannedDate = self::extractGridSimpleValue($normalized[$prefix . '_planned'] ?? null);
                    $executedDate = self::extractGridSimpleValue($normalized[$prefix . '_executed'] ?? null);

                    $frequencyValue = self::extractGridSimpleValue($normalized[$prefix . '_frequency'] ?? null);

                    if ($frequencyValue !== null) {
                        $frequency[$monthKey] = self::formatFrequency($frequencyValue);
                    }

                    if ($plannedDate !== null) {
                        $year = $year ?? self::extractYear($plannedDate);
                        $planned[$monthKey] = self::formatPlannerDate($plannedDate);
                    }

                    if ($executedDate !== null) {
                        $year = $year ?? self::extractYear($executedDate);
                        $executed[$monthKey] = self::formatPlannerDate($executedDate);
                    }
                }

                $rows[] = [
                    'name' => self::extractGridSimpleValue(
                        $normalized['equipmentInstrumentName'] ?? $normalized['equipmentName'] ?? null
                    ),
                    'code' => self::extractGridSimpleValue(
                        $normalized['equipmentInstrumentId']
                        ?? $normalized['equipmentId']
                        ?? $normalized['equipmentCode']
                        ?? null
                    ),
                    'location' => self::extractGridSimpleValue($normalized['location'] ?? null),
                    'remark' => self::extractGridSimpleValue($normalized['remark'] ?? $normalized['remarks'] ?? null),
                    'planned' => $planned,
                    'executed' => $executed,
                    'frequency' => $frequency,
                ];
            }
        }

        /* months */
        $months = [];

        foreach (self::MONTHS as $monthKey => $monthName) {
            $months[] = ['key' => $monthKey, 'name' => $monthName];
        }

        /* one table, rows flow over the pages */
        $total = count($rows);
        $tables = $total > 0
            ? [['from' => 1, 'to' => $total, 'equipment' => $rows]]
            : [];

        return [
            'year' => $year,
            'total' => $total,
            'months' => $months,
            'tables' => $tables,
        ];
    }

    /* monthly / two-yearly -> Monthly / Two-Yearly */
    private static function formatFrequency($value): string
    {
        return ucwords(strtolower(str_replace('_', ' ', trim((string) $value))), ' -');
    }

    /* year of date */
    private static function extractYear($date): ?string
    {
        if (is_string($date) && preg_match('/\b(20\d{2})\b/', $date, $match)) {
            return $match[1];
        }

        return null;
    }

    /* dd/mm/yyyy */
    private static function formatPlannerDate($date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }

        $date = trim((string) $date);

        try {
            if (preg_match('/^\d{1,2}[\/-]\d{1,2}[\/-]\d{4}$/', $date)) {
                return Carbon::createFromFormat('d/m/Y', str_replace('-', '/', $date))->format('d/m/Y');
            }

            if (preg_match('/^\d{4}-\d{2}-\d{2}/', $date)) {
                return Carbon::parse($date)->format('d/m/Y');
            }
        } catch (\Throwable $e) {
            return $date;
        }

        return $date;
    }

    /* safe json decode */
    private static function decodeArray($value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    private static function extractGridSimpleValue($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_array($value)) {
            if (array_key_exists('value', $value)) {
                return self::extractGridSimpleValue($value['value']);
            }

            if (array_key_exists('name', $value)) {
                return (string) $value['name'];
            }

            return null;
        }

        return is_scalar($value) ? (string) $value : null;
    }

    private static function getProcessFieldValue($fields, $key)
    {
        return $fields[$key]['value'] ?? null;
    }

    private static function getFieldsByKeys($fields, array $keys): array
    {
        $result = [];

        foreach ($keys as $key) {
            if (isset($fields[$key])) {
                $result[] = $fields[$key];
            }
        }

        return $result;
    }

    /* prepare fields */
    private static function prepareReportFields($fields): array
    {
        $result = [];

        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }

            $key = $field['key'] ?? '';
            $value = $field['value'] ?? null;

            if (str_contains(strtolower($key), 'attachment')) {
                if (!is_array($value) || empty($value)) {
                    $value = '-';
                }
            } elseif (is_array($value)) {
                if (isset($value['name'])) {
                    $value = $value['name'];
                } elseif (empty($value)) {
                    $value = '-';
                } else {
                    $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }

            if ($value === null || $value === '') {
                $value = '-';
            }

            $result[] = [
                'key' => $key,
                'label' => $field['label'] ?? self::formatFieldLabel($key),
                'value' => $value,
            ];
        }

        return $result;
    }

    private static function getAttachmentsByField($attachments, $attachmentField): array
    {
        if (!is_array($attachments)) {
            return [];
        }

        $result = [];

        foreach ($attachments as $attachment) {
            if (!is_array($attachment) || ($attachment['attachment_field'] ?? null) !== $attachmentField) {
                continue;
            }

            $result[] = [
                'name' => $attachment['name'] ?? $attachment['file_name'] ?? 'Attachment',
                'url' => $attachment['url'] ?? null,
            ];
        }

        return $result;
    }

    private static function formatFieldLabel($key): string
    {
        $key = str_replace(['_', '-'], ' ', $key);
        $key = preg_replace('/([a-z])([A-Z])/', '$1 $2', $key);
        $key = str_replace('/', ' / ', $key);

        return ucwords(strtolower(trim($key)));
    }
}