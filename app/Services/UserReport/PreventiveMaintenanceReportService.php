<?php
namespace App\Services\UserReport;

use App\Helpers\ResponseHelper;
use App\Helpers\PdfHelper;
use App\Models\ChecklistRecord;
use App\Models\Department;
use App\Models\ProcessRecord;
use App\Models\RecordActivityHistory;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Throwable;

class PreventiveMaintenanceReportService
{
    /* Checklist column widths */
    private const CHECKLIST_WEIGHTS = [
        'Check point' => 40,
        'Frequency' => 10,
        'Remarks' => 20,
        'Executed By (Sign & Date)' => 20,
    ];

    /* Generate preventive maintenance report */
    public static function generateReport($id)
    {
        try {
            $record = ProcessRecord::with(['process', 'department', 'initiator'])->findOrFail($id);
            $fields = self::mapProcessFields($record);
            $recordNumber = ($fields['recordNumber']['value'] ?? null) ?: $record->id;
            $initiationDate = $fields['dateOfInitiation']['value'] ?? null;

            if (!$initiationDate && $record->initiation_date) {
                $initiationDate = Carbon::parse($record->initiation_date)->format('d-m-Y H:i:s');
            }

            /* Prepare general information */
            $generalFields = self::prepareFields([
                self::makeField('recordNumber', 'Record Number', $recordNumber),
                self::makeField('process', 'Process', $record->process?->name),
                self::makeField('initiator', 'Initiator', $record->initiator?->name ?: ($fields['initiator']['value'] ?? null)),
                self::makeField('dateOfInitiation', 'Date of Initiation', $initiationDate),
                self::makeField('short_description', 'Short Description', $record->short_description ?: ($fields['short_description']['value'] ?? null)),
            ]);

            /* Prepare equipment information */
            $frequency = $fields['preventive_frequency']['value'] ?? $fields['preventiveFrequency']['value'] ?? null;

            $equipmentFields = self::prepareFields([
                self::makeField('equipmentInstrumentName', 'Equipment Name', $fields['equipmentInstrumentName']['value'] ?? null),
                self::makeField('equipmentInstrumentId', 'Equipment ID', $fields['equipmentInstrumentId']['value'] ?? null),
                self::makeField('block', 'Block', $fields['block']['value'] ?? null),
                self::makeField('department', 'Department', $fields['department']['value'] ?? null),
                self::makeField('location', 'Location', $fields['location']['value'] ?? null),
                self::makeField('preventive_frequency', 'Preventive Frequency', $frequency),
                self::makeField('remark', 'Remark', $fields['remark']['value'] ?? null),
                self::makeField('attachment', 'Attachment', $fields['attachment']['value'] ?? []),
            ]);

            /* Prepare first user department review */
            $userDepartmentFields = self::prepareFields([
                self::makeField(
                    'user_dept_selected_department',
                    'Select User Department',
                    self::resolveDepartment($fields['user_dept_selected_department']['value'] ?? null)
                ),
                self::makeField(
                    'user_dept_review_comments',
                    'User Department Review Comments',
                    $fields['user_dept_review_comments']['value'] ?? $fields['user_department_review_comments']['value'] ?? null
                ),
                self::makeField(
                    'user_dept_review_attachment',
                    'User Department Review Attachment',
                    $fields['user_dept_review_attachment']['value'] ?? $fields['user_department_review_attachment']['value'] ?? []
                ),
            ]);

            /* Prepare engineer department review */
            $engineerReviewFields = self::prepareFields([
                self::makeField(
                    'engineer_review_comments',
                    'Engineer Review Comments',
                    $fields['engineer_review_comments']['value'] ?? null
                ),
                self::makeField(
                    'engineer_review_attachment',
                    'Engineer Review Attachment',
                    $fields['engineer_review_attachment']['value'] ?? []
                ),
            ]);

            /* Prepare second user department review */
            $secondUserDepartmentFields = self::prepareFields([
                self::makeField(
                    'user_dept_second_selected_department',
                    'Select User Department',
                    self::resolveDepartment($fields['user_dept_second_selected_department']['value'] ?? null)
                ),
                self::makeField(
                    'user_dept_second_review_comments',
                    'User Department Review Comments',
                    $fields['user_dept_second_review_comments']['value'] ?? null
                ),
                self::makeField(
                    'user_dept_second_review_attachment',
                    'User Department Review Attachment',
                    $fields['user_dept_second_review_attachment']['value'] ?? []
                ),
            ]);

            /* Prepare QA approval information */
            $qaApprovalFields = self::prepareFields([
                self::makeField(
                    'qa_approval_remark',
                    'QA Approval Remark',
                    $fields['qa_approval_remark']['value'] ?? null
                ),
                self::makeField(
                    'qa_approval_comments',
                    'QA Approval Comments',
                    $fields['qa_approval_comments']['value'] ?? $fields['qa_review_comments']['value'] ?? null
                ),
                self::makeField(
                    'qa_approval_attachment',
                    'QA Approval Attachment',
                    $fields['qa_approval_attachment']['value'] ?? $fields['qa_review_attachment']['value'] ?? []
                ),
            ]);

            /* Prepare report sections */
            $sections = [
                [
                    'type' => 'fields',
                    'title' => 'General Information',
                    'fields' => $generalFields,
                ],
                [
                    'type' => 'fields',
                    'title' => 'Equipment Details',
                    'fields' => $equipmentFields,
                ],
                [
                    'type' => 'fields',
                    'title' => 'User Department Review',
                    'fields' => $userDepartmentFields,
                ],
            ];

            /* Include maintenance checklists */
            $sections = array_merge(
                $sections,
                self::prepareChecklists($record->id, $frequency)
            );

            /* Prepare additional comments */
            $commentsFields = self::prepareFields(
                self::selectFields($fields, ['comment', 'comments'])
            );

            if (!empty($commentsFields)) {
                $sections[] = [
                    'type' => 'fields',
                    'title' => 'Comments',
                    'fields' => $commentsFields,
                ];
            }

            /* Include remaining review sections */
            $sections[] = [
                'type' => 'fields',
                'title' => 'Engineer Department Review',
                'fields' => $engineerReviewFields,
            ];

            $sections[] = [
                'type' => 'fields',
                'title' => 'User Department Review',
                'fields' => $secondUserDepartmentFields,
            ];

            $sections[] = [
                'type' => 'fields',
                'title' => 'QA Approval',
                'fields' => $qaApprovalFields,
            ];

            /* Include cancellation details when available */
            $cancellationFields = self::prepareFields(
                self::selectFields($fields, [
                    'cancellation_remark',
                    'cancellation_attachment',
                ])
            );

            if (self::hasReportValues($cancellationFields)) {
                $sections[] = [
                    'type' => 'fields',
                    'title' => 'Cancellation Details',
                    'fields' => $cancellationFields,
                ];
            }

            /* Prepare electronic signature history */
            $esignHistory = RecordActivityHistory::with([
                'performedBy:id,username',
                'activity:id,name',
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

            /* Prepare report data */
            $data = [
                'header' => [
                    'company_name' => 'Shilpa Medicare Limited',
                    'report_title' => $record->process?->name ?? 'Preventive Maintenance',
                    'document_number' => $fields['documentNumber']['value'] ?? null,
                    'document_type' => $fields['documentType']['value'] ?? null,
                ],
                'sections' => array_values(array_filter(
                    $sections,
                    fn($section) => !empty($section['fields']) || !empty($section['rows'])
                )),
                'esign_history' => $esignHistory,
                'footer' => [
                    'generated_by' => auth()->user()?->name ?? 'System',
                    'generated_at' => now()->format('d-m-Y H:i:s'),
                ],
            ];

            $fileName = 'preventive-maintenance-' . preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $recordNumber) . '.pdf';

            /* Generate report using the common PDF helper */
            return PdfHelper::generate(
                'Reports.User.PreventiveMaintenanceReport',
                $data,
                $fileName,
                [
                    'recordNumber' => $recordNumber ?? $record->id,
                    'reportTitle' => $record->department?->name ?? '',
                    'heading' => $data['header']['report_title'] ?? '',
                    'orientation' => 'portrait',
                    'master' => false,
                ],
                static function () use ($data, $fileName) {
                    $pdf = Pdf::loadView('Reports.User.PreventiveMaintenanceReport', $data);
                    $pdf->setPaper('a4', 'portrait');
                    $pdf->setOption('defaultFont', 'DejaVu Sans');
                    return $pdf->stream($fileName);
                }
            );
        } catch (Throwable $e) {
            report($e);
            return ResponseHelper::error('Failed to generate preventive maintenance report.', 500);
        }
    }

    /* Map process data by field key */
    private static function mapProcessFields(ProcessRecord $record): array
    {
        $attachments = self::decodeArray($record->attachments);
        $result = [];

        foreach (self::decodeArray($record->process_data) as $item) {
            if (!is_array($item) || empty($item['key'])) {
                continue;
            }

            $key = (string) $item['key'];
            $value = $item['value'] ?? null;

            if (str_contains(strtolower($key), 'attachment')) {
                $value = self::attachmentList($attachments, $key, $value);
            } elseif (in_array($key, ['preventive_frequency', 'preventiveFrequency'], true) && is_string($value)) {
                $value = ucfirst($value);
            }

            $result[$key] = [
                'key' => $key,
                'label' => $item['label'] ?? $key,
                'value' => $value,
            ];
        }

        return $result;
    }

    /* Prepare maintenance checklist sections */
    private static function prepareChecklists($processRecordId, ?string $frequency): array
    {
        $sections = [];

        foreach (ChecklistRecord::where('process_record_id', $processRecordId)->get() as $checklist) {
            $data = self::decodeArray($checklist->getAttribute('checklist_data'));
            $rows = [];

            foreach ($data['questions'] ?? [] as $question) {
                $cells = [
                    'Check point' => self::cellText($question['question'] ?? null),
                ];

                if ($frequency) {
                    $cells['Frequency'] = $frequency;
                }

                foreach ($question['values'] ?? [] as $value) {
                    $columnName = $value['column_name'] ?? 'Column ' . ($value['column_id'] ?? '');
                    $cells[$columnName] = self::cellText($value['value'] ?? null);
                }

                $rows[] = $cells;
            }

            if (empty($rows)) {
                continue;
            }

            $labels = array_values(array_unique(array_merge(...array_map('array_keys', $rows))));
            $showSr = $data['include_serial_number'] ?? true;
            $srWeight = $showSr ? 4 : 0;
            $total = $srWeight + array_sum(array_map(
                fn($label) => self::CHECKLIST_WEIGHTS[$label] ?? 12,
                $labels
            ));

            $sections[] = [
                'type' => 'checklist',
                'title' => $data['checklist_name'] ?? 'Checklist',
                'show_sr' => $showSr,
                'sr_width' => round($srWeight / $total * 100, 2),
                'columns' => array_map(fn($label) => [
                    'label' => $label,
                    'width' => round((self::CHECKLIST_WEIGHTS[$label] ?? 12) / $total * 100, 2),
                ], $labels),
                'rows' => $rows,
            ];
        }

        return $sections;
    }

    /* Format checklist cell values */
    private static function cellText($value): string
    {
        if (is_array($value)) {
            if (array_key_exists('checked', $value)) {
                return !empty($value['checked'])
                    ? implode("\n", array_filter([
                        'Signed',
                        $value['signed_by'] ?? null,
                        $value['signed_at'] ?? null,
                    ]))
                    : '-';
            }

            $lines = [];

            foreach ($value as $key => $item) {
                if (is_scalar($item) && $item !== '') {
                    $lines[] = (is_string($key) ? $key . ' : ' : '• ') . $item;
                }
            }

            return !empty($lines) ? implode("\n", $lines) : '-';
        }

        return $value === null || $value === '' ? '-' : (string) $value;
    }

    /* Resolve department name */
    private static function resolveDepartment($value)
    {
        if (is_numeric($value)) {
            return \App\Support\RequestCache::remember('report.department_name.' . (int) $value, fn() => Department::whereKey((int) $value)->value('name')) ?? $value;
        }

        if (is_array($value)) {
            return $value['name'] ?? $value['label'] ?? null;
        }

        return $value;
    }

    /* Prepare attachment list */
    private static function attachmentList(array $recordAttachments, string $key, $fallback): array
    {
        $items = array_filter(
            $recordAttachments,
            fn($item) => is_array($item) && ($item['attachment_field'] ?? null) === $key
        );

        if (empty($items)) {
            $items = array_filter(is_array($fallback) ? $fallback : [], 'is_array');
        }

        return array_values(array_map(fn($item) => [
            'name' => $item['name'] ?? $item['file_name'] ?? 'Attachment',
            'url' => self::resolveUrl($item['url'] ?? null),
        ], $items));
    }

    /* Resolve attachment URL */
    private static function resolveUrl($url): ?string
    {
        if (!is_string($url) || trim($url) === '') {
            return null;
        }

        $url = trim($url);

        return preg_match('#^https?://#i', $url) ? $url : url($url);
    }

    /* Select fields by keys */
    private static function selectFields(array $fields, array $keys): array
    {
        return array_values(array_filter(
            array_map(fn($key) => $fields[$key] ?? null, $keys)
        ));
    }

    /* Prepare printable report fields */
    private static function prepareFields(array $fields): array
    {
        return array_map(function ($field) {
            $value = $field['value'] ?? null;
            $key = (string) ($field['key'] ?? '');

            if (str_contains(strtolower($key), 'attachment')) {
                $value = is_array($value) ? $value : [];
            } elseif (is_array($value)) {
                $value = $value['name'] ?? $value['label'] ?? (
                    !empty($value)
                        ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        : '-'
                );
            } elseif ($value === null || $value === '') {
                $value = '-';
            }

            return self::makeField($key, $field['label'] ?? '-', $value);
        }, $fields);
    }

    /* Check section values */
    private static function hasReportValues(array $fields): bool
    {
        foreach ($fields as $field) {
            $value = $field['value'] ?? null;

            if ($value !== null && $value !== '' && $value !== '-' && $value !== []) {
                return true;
            }
        }

        return false;
    }

    /* Create report field */
    private static function makeField(string $key, string $label, $value): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'value' => $value,
        ];
    }

    /* Decode JSON data safely */
    private static function decodeArray($value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if ($value instanceof \Illuminate\Support\Collection) {
            $value = $value->toArray();
        }

        return is_array($value) ? $value : [];
    }
}