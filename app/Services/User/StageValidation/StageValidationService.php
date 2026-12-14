<?php

namespace App\Services\User\StageValidation;

use App\Models\ChecklistRecord;
use App\Models\EquipmentMaster;
use App\Models\FieldInstrumentMaster;
use App\Models\GridRecord;
use App\Models\InstrumentMaster;
use App\Models\ProcessRecord;
use App\Models\SpareInstrumentMaster;

class StageValidationService
{
    private const BYPASS_VALIDATION_ACTIVITY_IDS = [
        /* cancel activity IDs */
        2, 10, 16, 24, 30, 32, 38, 46, 58, 66, 78, 80, 88, 94, 100, 106,

        /* More Info Required activity IDs */
        4, 6, 8, 12, 14, 18, 20, 22, 26, 28, 34, 36, 40,
        42, 44, 48, 50, 52, 54, 56, 60, 62, 64, 68, 70,
        72, 74, 76, 82, 84, 86, 90, 92, 96, 98, 102, 104,
        108, 110,
    ];

    private const RULES = [
        /* Calibration Planner and Management Validation */
        1 => [
            1 => [
                'process_fields' => [
                    'year' => 'Year',
                    'block' => 'Block',
                    'area' => 'Area',
                    'comment' => 'Comments',
                    'instrumentType' => 'Instrument Type',
                ],
                'grid_fields' => [
                    'equipmentInstrumentName' => 'Instrument Name',
                    'plannedDate' => 'Planned Date',
                ],
            ],
            3 => [
                'process_fields' => [
                    'hod_review_comments' => 'HOD/Designee Review Comments',
                ],
            ],
            5 => [
                'process_fields' => [
                    'user_dept_selected_department' => 'User Department',
                    'user_dept_review_comments' => 'User Dept Review Comments',
                ],
            ],
            7 => [
                'process_fields' => [
                    'qa_review_comments' => 'QA Review Comments',
                ],
            ],
        ],

        2 => [
            9 => [
                'process_fields' => [
                    'comments' => 'Comments',
                ],
                'named_grid_fields' => [
                    'masterInstrumentsDetails' => [
                        'label' => 'Master Instruments Details',
                        'fields' => [
                            'name' => 'Instrument Name',
                        ],
                    ],
                ],
                'skip_named_grid_when' => ['calibrationType' => 'Vendor'],
            ],
            11 => [
                'process_fields' => [
                    'implementorComments' => 'HOD/Designee Comments',
                ],
            ],
            13 => [
                'process_fields' => [
                    'qaReviewComments' => 'QA Review Comments',
                ],
            ],
        ],
        
        /* Calibration Addendum Planner and Management */
        3 => [
            15 => [
                'process_fields' => [
                    'year' => 'Year',
                    'block' => 'Block',
                    'area' => 'Area',
                    'instrumentType' => 'Instrument Type',
                    'comment' => 'Comments',
                ],
                'grid_fields' => [
                    'equipmentName' => 'Equipment Name',
                    'calibrationNextDueDate' => 'Calibration Next Due Date',
                ],
            ],
            17 => [
                'process_fields' => [
                    'hod_review_comments' => 'HOD / Designee Review Comments',
                ],
            ],
            19 => [
                'process_fields' => [
                    'user_dept_selected_department' => 'User Department',
                    'user_dept_review_comments' => 'User Dept Review Comments',
                ],
            ],
            21 => [
                'process_fields' => [
                    'qa_review_comments' => 'QA Review Comments',
                ],
            ],
        ],

        4 => [
            23 => [
                'process_fields' => [
                    'comments' => 'Comments',
                ],
                'named_grid_fields' => [
                    'masterInstrumentsDetails' => [
                        'label' => 'Master Instruments Details',
                        'fields' => [
                            'name' => 'Instrument Name',
                        ],
                    ],
                ],
                'skip_named_grid_when' => ['calibrationType' => 'Vendor'],
            ],
            25 => [
                'process_fields' => [
                    'implementorComments' => 'HOD/Designee Comment',
                ],
            ],
            27 => [
                'process_fields' => [
                    'qaReviewComments' => 'QA Review Comments',
                ],
            ],
        ],

        /* Unplanned Calibration Planner and Management Validation */
        5 => [
            29 => [
                'process_fields' => [
                    'year' => 'Year',
                    'block' => 'Block',
                    'area' => 'Area',
                    'comment' => 'Comments',
                    'instrumentType' => 'Instrument Type',
                ],
                'grid_fields' => [
                    'equipmentInstrumentName' => 'Instrument Name',
                    'plannedDate' => 'Planned Date',
                ],
            ],
        ],

        6 => [
            31 => [
                'process_fields' => [
                    'comments' => 'Comments',
                ],
                'named_grid_fields' => [
                    'masterInstrumentsDetails' => [
                        'label' => 'Master Instruments Details',
                        'fields' => [
                            'name' => 'Instrument Name',
                        ],
                    ],
                ],
                'skip_named_grid_when' => ['calibrationType' => 'Vendor'],
            ],
            33 => [
                'process_fields' => [
                    'implementorComments' => 'HOD/Designee Comments',
                ],
            ],
            35 => [
                'process_fields' => [
                    'qaReviewComments' => 'QA Review Comments',
                ],
            ],
        ],

        /* Preventive Planner and Management Validation */
        7 => [
            37 => [
                'process_fields' => [
                    'master_department' => 'Department',
                    'comment' => 'Comment',
                ],
                'grid_fields' => [
                    'equipmentInstrumentName' => 'Instrument Name',
                ],
                'monthly_schedule_required' => true,
            ],
            39 => [
                'process_fields' => [
                    'hod_review_comments' => 'HOD / Designee Review Comments',
                ],
            ],
            41 => [
                'process_fields' => [
                    'user_dept_review_comments' => 'QA Review Comments',
                    'user_dept_selected_department' => 'User Department',
                ],
            ],
            43 => [
                'process_fields' => [
                    'qa_review_comments' => 'QA Approver Comments',
                ],
            ],
        ],

        8 => [
            45 => [
                'process_fields' => [
                    'equipmentInstrumentName' => 'Equipment Name',
                    'equipmentInstrumentId' => 'Equipment Code',
                    'block' => 'Block',
                    'department' => 'Department',
                    'location' => 'Location',
                    'remark' => 'Remark',
                ],
            ],
            47 => [
                'process_fields' => [
                    'user_dept_selected_department' => 'User Department',
                    'user_dept_review_comments' => 'User Department Review Comments',
                ],
            ],
            51 => [
                'process_fields' => [
                    'engineer_review_comments' => 'Engineering Department Review Comments',
                ],
            ],
            53 => [
                'process_fields' => [
                    'user_dept_second_selected_department' => 'User Department',
                    'user_dept_second_review_comments' => 'User Department Review Comments',
                ],
            ],
            55 => [
                'process_fields' => [
                    'qa_approval_remark' => 'QA Approval Remark',
                ],
                'conditional_fields' => [
                    [
                        'when_key'   => 'qa_approval_remark',
                        'when_value' => 'If Any Other',
                        'required'   => [
                            'qa_approval_comments' => 'QA Approval Comments',
                        ],
                    ],
                ],
            ],
        ],

        /* Addendum Preventive Planner */
        9 => [
            57 => [
                'process_fields' => [
                    'year' => 'Year',
                    'block' => 'Block',
                    'comment' => 'Comment',
                ],
                'grid_fields' => [
                    'equipmentInstrumentName' => 'Instrument Name',
                ],
                'monthly_schedule_required' => true,
            ],
            59 => [
                'process_fields' => [
                    'hod_review_comments' => 'HOD/Designee Comment',
                ],
            ],
            61 => [
                'process_fields' => [
                    'user_dept_selected_department' => 'User Department',
                    'user_dept_review_comments' => 'User Department Comments',
                ],
            ],
            63 => [
                'process_fields' => [
                    'qa_review_comments' => 'QA Approval Remark',
                ],
            ],
        ],

        10 => [
            65 => [
                'process_fields' => [
                    'equipmentInstrumentName' => 'Equipment Name',
                    'equipmentInstrumentId' => 'Equipment Code',
                    'block' => 'Block',
                    'department' => 'Department',
                    'location' => 'Location',
                    'remark' => 'Remark',
                ],
            ],
            67 => [
                'process_fields' => [
                    'user_dept_selected_department' => 'User Department',
                    'user_dept_review_comments' => 'User Department Review Comments',
                ],
            ],
            71 => [
                'process_fields' => [
                    'engineer_review_comments' => 'Engineering HOD/Designee Review Comments',
                ],
            ],
            73 => [
                'process_fields' => [
                    'user_dept_second_selected_department' => 'User Department',
                    'user_dept_second_review_comments' => 'User Department Review Comments',
                ],
            ],
            75 => [
                'process_fields' => [
                    'qa_approval_comments' => 'QA Approval Remark',
                ],
                // 'conditional_fields' => [
                //     [
                //         'when_key'   => 'qa_approval_comments',
                //         'when_value' => 'If Any Other',
                //         'required'   => [
                //             'qa_approval_comments' => 'QA Approval Comments',
                //         ],
                //     ],
                // ],
            ],
        ],

        /* unplanned preventive planner and maintenance */
        11 => [
            77 => [
                'process_fields' => [
                    // 'year' => 'Year',
                    // 'block' => 'Block',
                    // 'instrumentType' => 'Instrument Type',
                    'comment' => 'Comment',
                    'master_department' => 'Department',
                ],
                'grid_fields' => [
                    // 'equipmentInstrumentName' => 'Instrument Name',
                    // 'frequency' => 'Frequency',
                ],
            ],
        ],
        
        12 => [
            79 => [
                'process_fields' => [
                    'equipmentInstrumentName' => 'Equipment Name',
                    'equipmentInstrumentId' => 'Equipment Code',
                    'block' => 'Block',
                    'department' => 'Department',
                    'location' => 'Location',
                    'remark' => 'Remark',
                ],
            ],
            83 => [
                'process_fields' => [
                    'engineer_review_comments' => 'Engineering Department Review Comments',
                ],
            ],
            85 => [
                'process_fields' => [
                    'qa_approval_remark' => 'QA Approval Remark',
                ],
                'conditional_fields' => [
                    [
                        'when_key'   => 'qa_approval_remark',
                        'when_value' => 'If Any Other',
                        'required'   => [
                            'qa_approval_comments' => 'QA Approval Comments',
                        ],
                    ],
                ],
            ],
        ],

        /* masters validation */
        13 => [
            89 => [
                'process_fields' => [
                    'hod_review_comments' => 'HOD/Designee Review Comments',
                ],
            ],
            91 => [
                'process_fields' => [
                    'qa_review_comments' => 'QA Approval Comment',
                ],
            ],
        ],

        14 => [
            95 => [
                'process_fields' => [
                    'hod_review_comments' => 'HOD/Designee Review Comments',
                ],
            ],
            97 => [
                'process_fields' => [
                    'qa_review_comments' => 'QA Approval Comment',
                ],
            ],
        ],

        15 => [
            101 => [
                'process_fields' => [
                    'hod_review_comments' => 'HOD/Designee Review Comments',
                ],
            ],
            103 => [
                'process_fields' => [
                    'qa_review_comments' => 'QA Approval Comment',
                ],
            ],
        ],

        16 => [
            107 => [
                'process_fields' => [
                    'hod_review_comments' => 'HOD/Designee Review Comments',
                ],
            ],
            109 => [
                'process_fields' => [
                    'qa_review_comments' => 'QA Approval Comment',
                ],
            ],
        ],
    ];

    public static function validateActivity(
        ProcessRecord|InstrumentMaster|FieldInstrumentMaster|SpareInstrumentMaster|EquipmentMaster $processRecord,
        int $activityId
    ): ?string {
        /* Skip validations for Cancel and More Info Required */
        if (in_array($activityId, self::BYPASS_VALIDATION_ACTIVITY_IDS, true)) {
            return null;
        }

        $processId = (int) $processRecord->process_id;
        $rules = self::RULES[$processId][$activityId] ?? null;

        if ($rules === null) {
            return null;
        }

        /* Validate master record fields */
        if (
            $processRecord instanceof InstrumentMaster ||
            $processRecord instanceof FieldInstrumentMaster ||
            $processRecord instanceof SpareInstrumentMaster ||
            $processRecord instanceof EquipmentMaster
        ) {
            foreach ($rules['process_fields'] ?? [] as $key => $label) {
                $value = $processRecord->getAttribute($key);

                if (!self::hasValue($value)) {
                    return "Please enter {$label} before proceeding.";
                }
            }

            return null;
        }

        /* Validate process record fields */
        $processData = self::normalize($processRecord->process_data);

        foreach ($rules['process_fields'] ?? [] as $key => $label) {
            $value = self::getProcessFieldValue($processData, $key);

            if (!self::hasValue($value)) {
                return "Please enter {$label} before proceeding.";
            }
        }

        /* Validate conditional process fields */
        foreach ($rules['conditional_fields'] ?? [] as $condition) {
            $whenValue = self::getProcessFieldValue(
                $processData,
                $condition['when_key']
            );

            if (
                !is_string($whenValue) ||
                mb_strtolower(trim($whenValue)) !== mb_strtolower(trim($condition['when_value']))
            ) {
                continue;
            }

            foreach ($condition['required'] as $key => $label) {
                $value = self::getProcessFieldValue($processData, $key);

                if (!self::hasValue($value)) {
                    return "Please enter {$label} before proceeding.";
                }
            }
        }

        /* Validate named grid fields */
        if (
            !empty($rules['named_grid_fields']) &&
            !self::shouldSkipNamedGrid($rules, $processData)
        ) {
            $validationError = self::validateNamedGridFields(
                $processRecord,
                $rules['named_grid_fields']
            );

            if ($validationError !== null) {
                return $validationError;
            }
        }

        /* Validate grid fields */
        if (
            !empty($rules['grid_fields']) ||
            !empty($rules['week_dates_required']) ||
            !empty($rules['monthly_schedule_required'])
        ) {
            $gridRecords = GridRecord::where(
                'process_record_id',
                $processRecord->id
            )->get();

            if ($gridRecords->isEmpty()) {
                return 'Please add at least one grid record before proceeding.';
            }

            $rowNumber = 0;

            foreach ($gridRecords as $gridRecord) {
                $gridData = self::normalize($gridRecord->grid_data);

                foreach ($gridData as $row) {
                    if (!is_array($row)) {
                        continue;
                    }

                    $rowNumber++;

                    /* Prepare grid row label */
                    $instrumentName = self::getGridFieldValue(
                        $row,
                        'equipmentInstrumentName'
                    );

                    $rowLabel = self::hasValue($instrumentName)
                        ? " ({$instrumentName})"
                        : '';

                    /* Validate required grid fields */
                    foreach ($rules['grid_fields'] ?? [] as $key => $label) {
                        $value = self::getGridFieldValue($row, $key);

                        if (!self::hasValue($value)) {
                            return "{$label} is required in grid row {$rowNumber}{$rowLabel}.";
                        }
                    }

                    /* Validate at least one monthly planned date and frequency */
                    if (!empty($rules['monthly_schedule_required'])) {
                        $months = [
                            'jan', 'feb', 'mar', 'apr', 'may', 'jun',
                            'jul', 'aug', 'sep', 'oct', 'nov', 'dec'
                        ];

                        $hasValidSchedule = false;

                        foreach ($months as $month) {
                            $plannedDate = self::getGridFieldValue(
                                $row,
                                $month . '_planned'
                            );

                            $frequency = self::getGridFieldValue(
                                $row,
                                $month . '_frequency'
                            );

                            if (
                                self::hasValue($plannedDate) &&
                                self::hasValue($frequency)
                            ) {
                                $hasValidSchedule = true;
                                break;
                            }
                        }

                        if (!$hasValidSchedule) {
                            return "At least one planned date and frequency is required in grid row {$rowNumber}{$rowLabel}.";
                        }
                    }

                    /* Validate weekly preventive dates */
                    if (!empty($rules['week_dates_required'])) {
                        $weekDates = self::normalize(
                            $gridRecord->week_dates_data
                        );

                        if (empty($weekDates)) {
                            return "Weekly preventive dates are required in grid row {$rowNumber}.";
                        }

                        $weeklyPreventive = self::getGridFieldValue(
                            $row,
                            'weeklyPreventive'
                        );

                        foreach ([
                            'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
                            'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec',
                        ] as $month) {
                            if (
                                !isset($weekDates[$month]) ||
                                !is_array($weekDates[$month])
                            ) {
                                return "Weekly preventive dates for {$month} are missing in grid row {$rowNumber}.";
                            }

                            $monthlyPlanned = is_array($weeklyPreventive)
                                ? ($weeklyPreventive[$month] ?? [])
                                : [];

                            foreach ($weekDates[$month] as $weekIndex => $date) {
                                $planned = $monthlyPlanned[$weekIndex]['planned'] ?? null;

                                if (
                                    self::hasValue($planned) &&
                                    !self::hasValue($date)
                                ) {
                                    return "A weekly preventive date is missing for {$month}, grid row {$rowNumber}.";
                                }
                            }
                        }
                    }
                }
            }

            /* Ensure at least one grid row exists */
            if ($rowNumber === 0) {
                return 'Please add at least one grid row before proceeding.';
            }
        }

        return null;
    }

    /* skip named grid validation when a process field matches */
    private static function shouldSkipNamedGrid(array $rules, array $processData): bool
    {
        foreach ($rules['skip_named_grid_when'] ?? [] as $key => $expected) {
            $value = self::getProcessFieldValue($processData, $key);

            if (is_array($value)) {
                $value = $value['value'] ?? $value['name'] ?? null;
            }

            if (
                is_string($value) &&
                mb_strtolower(trim($value)) === mb_strtolower(trim($expected))
            ) {
                return true;
            }
        }

        return false;
    }

    private static function getProcessFieldValue(
        array $data,
        string $key
    ) {
        foreach ($data as $field) {
            if (!is_array($field)) {
                continue;
            }

            if (($field['key'] ?? null) === $key) {
                return $field['value'] ?? null;
            }
        }

        return null;
    }

    /* Validate required fields in named grids */
    private static function validateNamedGridFields(
        ProcessRecord $processRecord,
        array $rules
    ): ?string {
        $gridRecords = GridRecord::where(
            'process_record_id',
            $processRecord->id
        )->get();

        foreach ($rules as $gridName => $gridRule) {
            $gridLabel = $gridRule['label'] ?? $gridName;
            $rowNumber = 0;

            foreach ($gridRecords as $gridRecord) {
                $gridData = self::normalize($gridRecord->grid_data);

                foreach ($gridData as $grid) {
                    if (
                        !is_array($grid) ||
                        ($grid['name'] ?? null) !== $gridName
                    ) {
                        continue;
                    }

                    $rows = self::normalize($grid['rows'] ?? []);

                    foreach ($rows as $row) {
                        $rowNumber++;

                        if (!is_array($row)) {
                            return "Invalid row {$rowNumber} in {$gridLabel}.";
                        }

                        /* Validate required fields in each row */
                        foreach ($gridRule['fields'] ?? [] as $key => $label) {
                            $value = self::getGridFieldValue($row, $key);

                            /* Unwrap nested field values */
                            while (is_array($value) && array_key_exists('value', $value)) {
                                $value = $value['value'];
                            }

                            if (
                                !self::hasValue($value) ||
                                (!is_string($value) && !is_int($value))
                            ) {
                                return "{$label} is required in row {$rowNumber} of {$gridLabel}.";
                            }
                        }
                    }
                }
            }

            /* Ensure at least one row exists in the required grid */
            if ($rowNumber === 0) {
                return "Please add at least one row in {$gridLabel} before proceeding.";
            }
        }

        return null;
    }

    private static function getGridFieldValue(
        array $row,
        string $key
    ) {
        if (!array_key_exists($key, $row)) {
            return null;
        }

        $field = $row[$key];

        if (is_array($field) && array_key_exists('value', $field)) {
            return $field['value'];
        }

        return $field;
    }

    private static function normalize($data): array
    {
        if ($data instanceof \Illuminate\Support\Collection) {
            $data = $data->toArray();
        }

        if (is_string($data)) {
            $decoded = json_decode($data, true);

            return is_array($decoded) ? $decoded : [];
        }

        if (is_object($data)) {
            $data = method_exists($data, 'toArray')
                ? $data->toArray()
                : (array) $data;
        }

        return is_array($data) ? $data : [];
    }

    private static function hasValue($value): bool
    {
        if ($value === null) {
            return false;
        }

        if (is_string($value) && trim($value) === '') {
            return false;
        }

        if (is_array($value) && empty($value)) {
            return false;
        }

        return true;
    }

    public static function validateChecklist($recordData, $checklistConfig): ?string
    {
        $record = self::normalize($recordData);
        $config = self::normalize($checklistConfig);

        if (empty($record) || empty($config)) {
            return null;
        }

        /* Match record to config by checklist name */
        $recordName = trim((string) ($record['checklist_name'] ?? ''));
        $configName = trim((string) ($config['checklist_name'] ?? ''));

        if ($recordName === '' || strcasecmp($recordName, $configName) !== 0) {
            return null;
        }

        /* Column id => header (from config) */
        $columnLabels = [];
        foreach ($config['data_columns'] ?? [] as $column) {
            $columnLabels[$column['id']] = $column['column_header'] ?? ('Column ' . $column['id']);
        }

        /* Record questions indexed by question_id */
        $recordQuestions = [];
        foreach ($record['questions'] ?? [] as $q) {
            if (is_array($q) && isset($q['question_id'])) {
                $recordQuestions[$q['question_id']] = $q;
            }
        }

        $serial = 0;

        foreach ($config['questions'] ?? [] as $configQuestion) {
            $questionId = $configQuestion['id'] ?? null;

            /* Validate only questions available in checklist record */
            if (!isset($recordQuestions[$questionId])) {
                continue;
            }

            $serial++;
            $questionText = $configQuestion['values'][1]
                ?? (is_array($configQuestion['values'] ?? null) ? (reset($configQuestion['values']) ?: '') : '');

            $recordQuestion = $recordQuestions[$questionId] ?? [];

            /* Column id => value for this question in the record */
            $valuesByColumn = [];
            foreach ($recordQuestion['values'] ?? [] as $v) {
                if (is_array($v) && isset($v['column_id'])) {
                    $valuesByColumn[$v['column_id']] = $v['value'] ?? null;
                }
            }

            foreach ($configQuestion['data_cells'] ?? [] as $columnId => $cell) {
                if (empty($cell['required'])) {
                    continue;
                }

                if (!self::hasChecklistValue($valuesByColumn[$columnId] ?? null)) {
                    $label = $columnLabels[$columnId] ?? "Column {$columnId}";
                    $rowLabel = $questionText !== '' ? " ({$questionText})" : '';

                    return "{$label} is required for question {$serial}{$rowLabel}.";
                }
            }
        }

        return null;
    }

    private static function hasChecklistValue($value): bool
    {
        /* Checkbox / e-sign style values: {"checked": true, ...} */
        if (is_array($value) && array_key_exists('checked', $value)) {
            return filter_var($value['checked'], FILTER_VALIDATE_BOOLEAN);
        }

        /* Plain checkbox stored as boolean */
        if (is_bool($value)) {
            return $value;
        }

        return self::hasValue($value);
    }

    public static function validateChecklistForActivity(
        ProcessRecord $processRecord,
        int $activityId
    ): ?string {

        /* Skip for Cancel and More Info Required */
        if (in_array($activityId, self::BYPASS_VALIDATION_ACTIVITY_IDS, true)) {
            return null;
        }

        if (empty($processRecord->equipment_id)) {
            return null;
        }

        $equipment = EquipmentMaster::find($processRecord->equipment_id); // adjust namespace if different

        $config = self::normalize($equipment?->checklist_config);

        if (empty($config)) {
            return null;
        }

        $checklistRecord = ChecklistRecord::where(
            'process_record_id',
            $processRecord->id
        )->first();

        /* No checklist saved yet: validate against an empty record so required fields still fail */
        $recordData = $checklistRecord
            ? self::normalize($checklistRecord->checklist_data)
            : [
                'checklist_name' => $config['checklist_name'] ?? null,
                'questions' => [],
            ];

        return self::validateChecklist($recordData, $config);
    }
}
