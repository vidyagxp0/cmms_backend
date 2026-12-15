<?php

namespace App\Services\UserReport;

use App\Helpers\ResponseHelper;
use App\Helpers\PdfHelper;
use App\Models\Department;
use App\Models\EquipmentMaster; // TODO: change to your equipment masters model
use App\Models\ProcessRecord;
use App\Models\RecordActivityHistory;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Throwable;

class AddendumPreventiveManagementReport
{
    /* Labels helper */
    private const LABEL_OVERRIDES = [
        'equipmentInstrumentId' => 'Equipment ID',
    ];

    /* Generate addendum preventive maintenance report */
    public static function generateReport($id)
    {
        try {
            $record = ProcessRecord::with([
                'process',
                'stage',
                'department',
                'initiator',
                'gridRecords',
                'checklistRecords',
            ])->findOrFail($id);

            $fields = self::mapProcessFields($record->process_data);
            $recordAttachments = self::decodeArray($record->attachments);

            /* Resolve attachment values */
            foreach ($fields as $key => &$field) {
                if (str_contains(strtolower($key), 'attachment')) {
                    $field['value'] = self::getAttachments(
                        $recordAttachments,
                        $key,
                        $field['value'] ?? null
                    );
                }
            }

            unset($field);

            /* Resolve department names */
            $departmentKeys = [
                'department',
                'user_dept_selected_department',
                'user_dept_second_selected_department',
            ];

            $departmentIds = [];

            foreach ($departmentKeys as $key) {
                if (
                    isset($fields[$key]) &&
                    is_numeric($fields[$key]['value'] ?? null)
                ) {
                    $departmentIds[] = $fields[$key]['value'];
                }
            }

            $departmentNames = !empty($departmentIds)
                ? Department::whereIn('id', array_unique($departmentIds))
                    ->pluck('name', 'id')
                    ->toArray()
                : [];

            foreach ($departmentKeys as $key) {
                if (
                    isset($fields[$key]) &&
                    is_numeric($fields[$key]['value'] ?? null)
                ) {
                    $departmentId = $fields[$key]['value'];

                    $fields[$key]['value'] =
                        $departmentNames[$departmentId] ?? $departmentId;
                }
            }

            /* Prepare document information */
            $documentNumber = self::fieldValue($fields, 'documentNumber');
            $documentType = self::fieldValue($fields, 'documentType');

            $recordNumber = self::fieldValue($fields, 'recordNumber')
                ?: $record->id;

            $initiationDate = self::fieldValue(
                $fields,
                'dateOfInitiation'
            );

            if (!$initiationDate && $record->initiation_date) {
                $initiationDate = Carbon::parse(
                    $record->initiation_date
                )->format('d-m-Y H:i:s');
            }

            /* Prepare general information */
            $generalFields = self::prepareFields([
                self::makeField(
                    'recordNumber',
                    'Record Number',
                    $recordNumber
                ),
                self::makeField(
                    'process',
                    'Process',
                    $record->process?->name
                ),
                self::makeField(
                    'initiator',
                    'Initiator',
                    self::fieldValue($fields, 'initiator')
                        ?: $record->initiator?->name
                ),
                self::makeField(
                    'dateOfInitiation',
                    'Date of Initiation',
                    $initiationDate
                ),
                self::makeField(
                    'short_description',
                    'Short Description',
                    self::fieldValue($fields, 'short_description')
                        ?: $record->short_description
                ),
            ]);

            /* Prepare equipment information */
            $maintenanceKeys = [
                'equipmentInstrumentName',
                'equipmentInstrumentId',
                'block',
                'department',
                'location',
                'previousPreventiveDate',
                'nextPreventiveDate',
                'preventive_frequency',
                'preventiveFrequency',
            ];

            $maintenanceFields = self::prepareFields(
                self::selectFields($fields, $maintenanceKeys)
            );

            /* Equipment frequency fallback */
            $equipmentFrequency =
                self::fieldValue($fields, 'preventive_frequency')
                ?? self::fieldValue($fields, 'preventiveFrequency');

            $equipmentFrequency = is_string($equipmentFrequency)
                && trim($equipmentFrequency) !== ''
                    ? ucfirst(trim($equipmentFrequency))
                    : null;

            $sections = [
                [
                    'type' => 'fields',
                    'title' => 'General Information',
                    'fields' => $generalFields,
                ],
                [
                    'type' => 'fields',
                    'title' => 'Equipment Details',
                    'fields' => $maintenanceFields,
                ],
            ];

            /* Prepare initial remarks and attachments */
            $initialFields = self::prepareFields(
                self::selectFields($fields, [
                    'remark',
                    'comment',
                    'comments',
                    'attachment',
                ])
            );

            if (!empty($initialFields)) {
                $sections[] = [
                    'type' => 'fields',
                    'title' => null,
                    'fields' => $initialFields,
                ];
            }

            /* Prepare existing maintenance grid */
            $grid = self::prepareGrid($record->gridRecords);

            if (!empty($grid['rows']) && !empty($grid['columns'])) {
                $sections[] = [
                    'type' => 'grid',
                    'title' => 'Preventive Maintenance Planner',
                    'columns' => $grid['columns'],
                    'rows' => $grid['rows'],
                    'sr_width' => $grid['sr_width'],
                ];
            }

            /* Prepare user department review */
            $userReviewFields = self::prepareFields(
                self::selectFields($fields, [
                    'user_dept_selected_department',
                    'user_dept_review_comments',
                    'user_dept_review_attachment',
                ])
            );

            if (!empty($userReviewFields)) {
                $sections[] = [
                    'type' => 'fields',
                    'title' => null,
                    'fields' => $userReviewFields,
                ];
            }

            /* Checklist configuration from equipment master */
            $masterChecklists = self::masterChecklists($record, $fields);

            /* Prepare checklist records */
            foreach (
                self::prepareChecklists(
                    $record,
                    $equipmentFrequency,
                    $masterChecklists
                ) as $checklist
            ) {
                $sections[] = $checklist;
            }

            /* Prepare engineering department review */
            $engineerReviewFields = self::prepareFields(
                self::selectFields($fields, [
                    'engineer_review_comments',
                    'engineer_review_attachment',
                ])
            );

            /* Prepare second user department review */
            $secondReviewFields = self::prepareFields(
                self::selectFields($fields, [
                    'user_dept_second_selected_department',
                    'user_dept_second_review_comments',
                    'user_dept_second_review_attachment',
                ])
            );

            /* Prepare QA approval */
            $qaFields = self::prepareFields(
                self::selectFields($fields, [
                    'qa_approval_remark',
                    'qa_approval_comments',
                    'qa_approval_attachment',
                ])
            );

            /* Combine remaining review fields */
            $reviewFields = array_merge(
                $engineerReviewFields,
                $secondReviewFields,
                $qaFields
            );

            if (!empty($reviewFields)) {
                $sections[] = [
                    'type' => 'fields',
                    'title' => null,
                    'fields' => $reviewFields,
                ];
            }

            /* Prepare cancellation details */
            $cancellationFields = self::prepareFields(
                self::selectFields($fields, [
                    'cancellation_remark',
                    'cancellation_attachment',
                ])
            );

            if (!empty($cancellationFields)) {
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
                ->map(fn ($item) => [
                    'user_name' => $item->performedBy?->username ?? '-',
                    'activity_name' => $item->activity?->name ?? '-',
                    'performed_at' => $item->performed_at
                        ? Carbon::parse($item->performed_at)
                            ->format('d-m-Y H:i:s')
                        : '-',
                ])
                ->toArray();

            /* Prepare report data */
            $data = [
                'header' => [
                    'company_name' => 'Shilpa Medicare Limited',
                    'report_title' => 'Addendum Preventive Maintenance Report',
                    'document_number' => $documentNumber ?: '-',
                    'document_type' => $documentType ?: '-',
                ],
                'tabs' => [
                    [
                        'tab_title' => 'Preventive Maintenance',
                        'sections' => $sections,
                    ],
                ],
                'esign_history' => $esignHistory,
                'reviewRows' => [],
                'footer' => [
                    'generated_by' => auth()->user()?->name ?? 'System',
                    'generated_at' => now()->format('d-m-Y H:i:s'),
                ],
            ];

            $fileName = preg_replace(
                '/[^A-Za-z0-9._-]/',
                '-',
                (string) $recordNumber
            );

            /* Generate report using common PDF helper */
            return PdfHelper::generate(
                'Reports.User.AddendumPreventiveManagementReport',
                $data,
                'preventive-maintenance-' . $fileName . '.pdf',
                [
                    'recordNumber' => $recordNumber ?? $record->id,
                    'reportTitle' => $record->department?->name ?? '',
                    'heading' => $data['header']['report_title'] ?? '',
                    'orientation' => 'landscape',
                    'master' => false,
                ],
                static function () use ($data, $fileName) {
                    $pdf = Pdf::loadView(
                        'Reports.User.AddendumPreventiveManagementReport',
                        $data
                    );

                    $pdf->setPaper('a4', 'landscape');
                    $pdf->setOption('defaultFont', 'DejaVu Sans');

                    return $pdf->stream(
                        'preventive-maintenance-' . $fileName . '.pdf'
                    );
                }
            );
        } catch (Throwable $e) {
            report($e);

            return ResponseHelper::error(
                'Failed to generate preventive maintenance report.',
                500
            );
        }
    }

    /* Prepare checklist sections */
    private static function prepareChecklists(
        ProcessRecord $record,
        ?string $equipmentFrequency,
        array $masterChecklists = []
    ): array {
        $sections = [];

        foreach ($record->checklistRecords ?? [] as $checklistRecord) {
            $checklist = self::decodeArray(
                $checklistRecord->checklist_data
            );

            if (
                empty($checklist['questions']) ||
                !is_array($checklist['questions'])
            ) {
                continue;
            }

            $columns = [];
            $rows = [];

            /* Matching checklist configuration from equipment master */
            $masterChecklist = self::findMasterChecklist(
                $masterChecklists,
                (string) ($checklist['checklist_name'] ?? '')
            );

            /* Per-question frequency */
            $frequencyMap = self::questionFrequencyMap(
                $masterChecklist,
                $checklist['questions']
            );

            /* Prepare dynamic checklist columns */
            foreach ($checklist['questions'] as $question) {
                if (!is_array($question)) {
                    continue;
                }

                foreach ($question['values'] ?? [] as $cell) {
                    if (!is_array($cell)) {
                        continue;
                    }

                    $columnId = $cell['column_id'] ?? null;

                    if ($columnId === null) {
                        continue;
                    }

                    $key = 'column_' . $columnId;

                    if (!isset($columns[$key])) {
                        $columns[$key] = [
                            'key' => $key,
                            'label' => $cell['column_name']
                                ?? self::label($key),
                        ];
                    }
                }
            }

            /* Prepare checklist question rows */
            $hasFrequency = false;

            foreach ($checklist['questions'] as $question) {
                if (!is_array($question)) {
                    continue;
                }

                /* Own / master frequency */
                $frequency = self::resolveQuestionFrequency(
                    $question,
                    $frequencyMap
                );

                /*
                 * Equipment frequency only when no master checklist
                 * configuration exists; otherwise every row would
                 * repeat the same value.
                 */
                if ($frequency === null && $masterChecklist === null) {
                    $frequency = $equipmentFrequency;
                }

                if ($frequency !== null) {
                    $hasFrequency = true;
                }

                $row = [
                    'question' => $question['question'] ?? '-',
                    'frequency' => $frequency ?? '-',
                ];

                foreach ($columns as $key => $column) {
                    $row[$key] = '-';
                }

                foreach ($question['values'] ?? [] as $cell) {
                    if (!is_array($cell)) {
                        continue;
                    }

                    $columnId = $cell['column_id'] ?? null;

                    if ($columnId === null) {
                        continue;
                    }

                    $key = 'column_' . $columnId;

                    $row[$key] = self::formatChecklistValue(
                        $cell['value'] ?? null
                    );
                }

                $rows[] = $row;
            }

            /* Prepare checklist column widths */
            $includeSerialNumber = (bool) (
                $checklist['include_serial_number'] ?? true
            );

            $srWidth = $includeSerialNumber ? 4 : 0;
            $frequencyWidth = $hasFrequency ? 9 : 0;

            $questionWidth = empty($columns)
                ? 100 - $srWidth - $frequencyWidth
                : 36;

            $remainingWidth = 100
                - $srWidth
                - $frequencyWidth
                - $questionWidth;

            $columnWidth = count($columns)
                ? round($remainingWidth / count($columns), 2)
                : 0;

            foreach ($columns as &$column) {
                $column['width'] = $columnWidth;
            }

            unset($column);

            $checklistColumns = [
                [
                    'key' => 'question',
                    'label' => 'Check Point',
                    'width' => $questionWidth,
                ],
            ];

            if ($hasFrequency) {
                $checklistColumns[] = [
                    'key' => 'frequency',
                    'label' => 'Frequency',
                    'width' => $frequencyWidth,
                ];
            }

            $checklistColumns = array_merge(
                $checklistColumns,
                array_values($columns)
            );

            $sections[] = [
                'type' => 'checklist',
                'title' => $checklist['checklist_name']
                    ?? 'Preventive Maintenance Checklist',
                'columns' => $checklistColumns,
                'rows' => $rows,
                'sr_width' => $srWidth,
                'include_serial_number' => $includeSerialNumber,
            ];
        }

        return $sections;
    }

    /* Question frequencies from equipment master + saved record */
    private static function questionFrequencyMap(
        ?array $masterChecklist,
        array $recordQuestions
    ): array {
        $frequencyMap = [
            'id' => [],
            'text' => [],
        ];

        /* Master config first: {"id":1,"values":{"1":"text"},"frequency":"Monthly"} */
        $questionColumnIds = array_map(
            static fn ($col) => (string) ($col['id'] ?? ''),
            (array) ($masterChecklist['question_columns'] ?? [])
        );

        foreach ((array) ($masterChecklist['questions'] ?? []) as $question) {
            if (!is_array($question)) {
                continue;
            }

            $frequency = self::extractQuestionFrequency($question);

            if ($frequency === null) {
                continue;
            }

            if (isset($question['id'])) {
                $frequencyMap['id'][(string) $question['id']] = $frequency;
            }

            $text = self::masterQuestionText($question, $questionColumnIds);

            if ($text !== null) {
                $frequencyMap['text'][self::normaliseText($text)] = $frequency;
            }
        }

        /* Saved record values override master (if record stores its own) */
        foreach ($recordQuestions as $question) {
            if (!is_array($question)) {
                continue;
            }

            $frequency = self::extractQuestionFrequency($question);

            if ($frequency === null) {
                continue;
            }

            $questionId = $question['id']
                ?? $question['question_id']
                ?? null;

            $questionText = $question['question']
                ?? $question['question_text']
                ?? null;

            if ($questionId !== null) {
                $frequencyMap['id'][(string) $questionId] = $frequency;
            }

            if (is_string($questionText) && trim($questionText) !== '') {
                $frequencyMap['text'][self::normaliseText($questionText)] = $frequency;
            }
        }

        return $frequencyMap;
    }

    /* Load checklist configuration(s) from equipment master */
    private static function masterChecklists(
        ProcessRecord $record,
        array $fields
    ): array {
        $equipmentId = self::fieldValue($fields, 'equipmentDbId');

        if (!$equipmentId) {
            foreach ($record->gridRecords ?? [] as $gridRecord) {
                foreach (self::decodeArray($gridRecord->grid_data) as $row) {
                    $value = $row['equipmentDbId'] ?? null;
                    $value = is_array($value) ? ($value['value'] ?? null) : $value;

                    if ($value) {
                        $equipmentId = $value;
                        break 2;
                    }
                }
            }
        }

        if (!$equipmentId) {
            return [];
        }

        // TODO: adjust model + column name to your equipment masters table
        $equipment = EquipmentMaster::find($equipmentId);

        if (!$equipment) {
            return [];
        }

        $config = self::decodeArray($equipment->checklist_config);

        /* Single checklist object or a list of checklists */
        return isset($config['questions']) ? [$config] : array_values(
            array_filter($config, 'is_array')
        );
    }

    /* Match record checklist to master checklist by name */
    private static function findMasterChecklist(
        array $masterChecklists,
        string $checklistName
    ): ?array {
        $name = self::normaliseText($checklistName);

        foreach ($masterChecklists as $checklist) {
            if (
                self::normaliseText((string) ($checklist['checklist_name'] ?? '')) === $name
            ) {
                return $checklist;
            }
        }

        /* Only one checklist configured: use it */
        return count($masterChecklists) === 1 ? $masterChecklists[0] : null;
    }

    /* Question text from master config values */
    private static function masterQuestionText(
        array $question,
        array $questionColumnIds
    ): ?string {
        $values = (array) ($question['values'] ?? []);

        foreach ($questionColumnIds as $columnId) {
            if (isset($values[$columnId]) && is_string($values[$columnId])) {
                return $values[$columnId];
            }
        }

        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return $question['question'] ?? null;
    }

    /* Normalise text for matching */
    private static function normaliseText(string $text): string
    {
        return strtolower(preg_replace('/\s+/', ' ', trim($text)));
    }

    /* Resolve frequency for individual checklist question */
    private static function resolveQuestionFrequency(
        array $question,
        array $frequencyMap
    ): ?string {
        $frequency = self::extractQuestionFrequency($question);

        if ($frequency !== null) {
            return $frequency;
        }

        if (
            array_key_exists('frequency_enabled', $question) &&
            !filter_var(
                $question['frequency_enabled'],
                FILTER_VALIDATE_BOOLEAN
            )
        ) {
            return null;
        }

        $questionId = $question['id']
            ?? $question['question_id']
            ?? null;

        if (
            $questionId !== null &&
            isset($frequencyMap['id'][(string) $questionId])
        ) {
            return $frequencyMap['id'][(string) $questionId];
        }

        $questionText = $question['question']
            ?? $question['question_text']
            ?? null;

        if (
            is_string($questionText) &&
            trim($questionText) !== ''
        ) {
            $key = self::normaliseText($questionText);

            if (isset($frequencyMap['text'][$key])) {
                return $frequencyMap['text'][$key];
            }
        }

        return null;
    }

    /* Extract frequency from checklist question */
    private static function extractQuestionFrequency(
        array $question
    ): ?string {
        if (
            array_key_exists('frequency_enabled', $question) &&
            !filter_var(
                $question['frequency_enabled'],
                FILTER_VALIDATE_BOOLEAN
            )
        ) {
            return null;
        }

        $frequency = $question['frequency']
            ?? $question['preventive_frequency']
            ?? $question['preventiveFrequency']
            ?? null;

        if (!is_string($frequency) || trim($frequency) === '') {
            return null;
        }

        return ucfirst(trim($frequency));
    }

    /* Format checklist values and execution details */
    private static function formatChecklistValue($value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            if (array_key_exists('checked', $value)) {
                $checked = filter_var(
                    $value['checked'],
                    FILTER_VALIDATE_BOOLEAN
                );

                $details = [
                    $checked ? 'Executed' : 'Not Executed',
                ];

                if ($checked) {
                    if (!empty($value['signed_by'])) {
                        $details[] = 'Signed By: '
                            . $value['signed_by'];
                    }

                    if (!empty($value['signed_at'])) {
                        $details[] = 'Signed At: '
                            . $value['signed_at'];
                    }

                    if (array_key_exists('authenticated', $value)) {
                        $authenticated = filter_var(
                            $value['authenticated'],
                            FILTER_VALIDATE_BOOLEAN
                        );

                        $details[] = 'Authenticated: '
                            . ($authenticated ? 'Yes' : 'No');
                    }
                }

                return implode("\n", $details);
            }

            return empty($value)
                ? '-'
                : (
                    json_encode(
                        $value,
                        JSON_UNESCAPED_UNICODE |
                        JSON_UNESCAPED_SLASHES
                    ) ?: '-'
                );
        }

        return is_scalar($value) ? (string) $value : '-';
    }

    /* Map process data by key */
    private static function mapProcessFields($value): array
    {
        $result = [];

        foreach (self::decodeArray($value) as $item) {
            if (!is_array($item) || empty($item['key'])) {
                continue;
            }

            $key = (string) $item['key'];

            $result[$key] = [
                'key' => $key,
                'label' => self::LABEL_OVERRIDES[$key]
                    ?? $item['label']
                    ?? self::label($key),
                'value' => $item['value'] ?? null,
            ];
        }

        return $result;
    }

    /* Prepare grid rows and dynamic columns */
    private static function prepareGrid($gridRecords): array
    {
        $skipKeys = [
            'row_id',
            'equipmentDbId',
            'weeklyPreventive',
            'monthlyCalibration',
            'calibrationFrequencyStartDate',
        ];

        $columns = [];
        $rows = [];

        foreach ($gridRecords ?? [] as $gridRecord) {
            foreach (
                self::decodeArray($gridRecord->grid_data) as $gridRow
            ) {
                if (!is_array($gridRow)) {
                    continue;
                }

                $row = [];

                foreach ($gridRow as $key => $field) {
                    if (in_array($key, $skipKeys, true)) {
                        continue;
                    }

                    $value = is_array($field)
                        && array_key_exists('value', $field)
                            ? $field['value']
                            : $field;

                    if (is_array($value)) {
                        continue;
                    }

                    if (!isset($columns[$key])) {
                        $columns[$key] = [
                            'key' => $key,
                            'label' => self::LABEL_OVERRIDES[$key]
                                ?? self::cleanLabel(
                                    is_array($field)
                                        ? (
                                            $field['label']
                                            ?? self::label($key)
                                        )
                                        : self::label($key)
                                ),
                        ];
                    }

                    $row[$key] = self::formatGridValue($value);
                }

                if ($row) {
                    $rows[] = $row;
                }
            }
        }

        $weights = [
            'equipmentInstrumentName' => 12,
            'equipmentInstrumentId' => 10,
            'location' => 10,
            'remark' => 8,
        ];

        $srWeight = 3;
        $defaultWeight = 7;
        $totalWeight = $srWeight;

        foreach ($columns as $key => $column) {
            $totalWeight += $weights[$key] ?? $defaultWeight;
        }

        foreach ($columns as $key => &$column) {
            $column['width'] = round(
                (
                    ($weights[$key] ?? $defaultWeight)
                    / $totalWeight
                ) * 100,
                2
            );
        }

        unset($column);

        return [
            'columns' => array_values($columns),
            'rows' => $rows,
            'sr_width' => round(
                ($srWeight / $totalWeight) * 100,
                2
            ),
        ];
    }

    /* Build one compact review row */
    private static function makeReviewRow(
        array $fields,
        string $commentKey,
        string $commentLabel,
        string $attachmentKey,
        string $attachmentLabel
    ): ?array {
        if (
            !isset($fields[$commentKey]) &&
            !isset($fields[$attachmentKey])
        ) {
            return null;
        }

        return [
            self::makeField(
                $commentKey,
                $commentLabel,
                self::normaliseValue(
                    $fields[$commentKey]['value'] ?? null
                )
            ),
            self::makeField(
                $attachmentKey,
                $attachmentLabel,
                self::normaliseAttachments(
                    $fields[$attachmentKey]['value'] ?? null
                )
            ),
        ];
    }

    /* Select fields by their process-data keys */
    private static function selectFields(
        array $fields,
        array $keys
    ): array {
        $result = [];

        foreach ($keys as $key) {
            if (isset($fields[$key])) {
                $result[] = $fields[$key];
            }
        }

        return $result;
    }

    /* Resolve attachments from process record */
    private static function getAttachments(
        array $attachments,
        string $key,
        $fallback
    ): array {
        $result = [];

        foreach ($attachments as $item) {
            if (
                !is_array($item) ||
                ($item['attachment_field'] ?? null) !== $key
            ) {
                continue;
            }

            $result[] = [
                'name' => $item['name']
                    ?? $item['file_name']
                    ?? 'Attachment',
                'file_name' => $item['file_name'] ?? null,
                'path' => $item['path'] ?? null,
                'url' => $item['url'] ?? null,
            ];
        }

        return $result ?: self::normaliseAttachments($fallback);
    }

    /* Normalise attachment values */
    private static function normaliseAttachments($value): array
    {
        if (is_string($value) && $value !== '') {
            return [
                [
                    'name' => basename($value),
                    'url' => $value,
                ],
            ];
        }

        if (!is_array($value) || empty($value)) {
            return [];
        }

        $result = [];

        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $result[] = [
                    'name' => basename($item),
                    'url' => $item,
                ];
            } elseif (is_array($item)) {
                $result[] = [
                    'name' => $item['name']
                        ?? $item['file_name']
                        ?? 'Attachment',
                    'file_name' => $item['file_name'] ?? null,
                    'url' => $item['url'] ?? null,
                    'path' => $item['path'] ?? null,
                ];
            }
        }

        return $result;
    }

    /* Prepare printable fields */
    private static function prepareFields(array $fields): array
    {
        $result = [];

        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }

            $key = strtolower(
                (string) ($field['key'] ?? '')
            );

            $value = $field['value'] ?? null;

            $value = str_contains($key, 'attachment')
                ? self::normaliseAttachments($value)
                : self::normaliseValue($value);

            $result[] = [
                'key' => $field['key'] ?? '',
                'label' => $field['label'] ?? '-',
                'value' => $value,
            ];
        }

        return $result;
    }

    /* Format values for report output */
    private static function normaliseValue($value)
    {
        if (is_array($value)) {
            if (isset($value['name'])) {
                return $value['name'];
            }

            return empty($value)
                ? '-'
                : (
                    json_encode(
                        $value,
                        JSON_UNESCAPED_UNICODE |
                        JSON_UNESCAPED_SLASHES
                    ) ?: '-'
                );
        }

        return $value !== null && $value !== ''
            ? $value
            : '-';
    }

    /* Create report field */
    private static function makeField(
        string $key,
        string $label,
        $value
    ): array {
        return [
            'key' => $key,
            'label' => $label,
            'value' => $value,
        ];
    }

    /* Read process field value */
    private static function fieldValue(
        array $fields,
        string $key
    ) {
        return $fields[$key]['value'] ?? null;
    }

    /* Decode JSON values safely */
    private static function decodeArray($value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    /* Format grid cell */
    private static function formatGridValue($value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        return is_scalar($value)
            ? (string) $value
            : '-';
    }

    /* Clean report label */
    private static function cleanLabel(string $label): string
    {
        return trim(ltrim($label, '* '));
    }

    /* Convert key to readable label */
    private static function label(string $key): string
    {
        $key = preg_replace(
            '/([a-z])([A-Z])/',
            '$1 $2',
            $key
        );

        return ucwords(
            str_replace(['_', '-'], ' ', $key)
        );
    }
}