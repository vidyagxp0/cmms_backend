<?php

namespace App\Services\Automation;

use App\Helpers\YearlyCalibrationHelper;
use App\Helpers\UserAuditHelper;
use App\Models\GridRecord;
use App\Models\Process;
use App\Models\ProcessRecord;
use App\Models\Stage;
use App\Models\User;
use App\Services\Notification\ActivityNotificationService;
use App\Services\User\ProcessRecordService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class YearlyCalibrationPlannerService
{
    private const PLANNER = 1;
    private const ADDENDUM = 3;
    private const ADDENDUM_CHILD = 4;
    private const TIMEZONE = 'Asia/Kolkata';
    private const RUNS = 'yearly_calibration_planner_runs';

    private const MASTER_TABLES = [
        'field instrument' => 'field_instrument_masters',
        'master instrument' => 'instrument_masters',
        'spare instrument' => 'spare_instrument_masters',
    ];

    private const FIELD_MAP = [
        'equipmentInstrumentId' => [
            'instrumentId',
            'Equipment / Instrument ID'
        ],
        'model' => [
            'modelNo',
            'Model'
        ],
        'instrumentrange' => [
            'instrumentRange',
            'Instrument Range'
        ],
        'operatingrange' => [
            'operatingRange',
            'Operating Range'
        ],
        'calibrationTestPoints' => [
            'calibrationTestPoint',
            'Calibration Test Points'
        ],
    ];

    /* Generate yearly calibration planners */
    public static function generate(int $year, bool $dryRun = false): array
    {
        $now = CarbonImmutable::now(self::TIMEZONE);

        if (!$dryRun && $year !== $now->year) {
            throw new RuntimeException(
                'Only the current year can be generated.'
            );
        }

        $result = DB::transaction(function () use ($year, $dryRun, $now) {

            /* Serialize annual calibration generation */
            Process::whereKey(self::PLANNER)
                ->lockForUpdate()
                ->firstOrFail();

            $start = CarbonImmutable::create(
                $year,
                1,
                1,
                0,
                0,
                0,
                self::TIMEZONE
            );

            $cutoff = $start->utc()->toDateTimeString();

            $previousStart = $start->subYear()
                ->utc()
                ->toDateTimeString();

            /* Select latest typed planners */
            $previous = ProcessRecord::where('process_id', self::PLANNER)
                ->where('created_at', '<', $cutoff)
                ->whereHas('stage', function ($query) {
                    $query->whereRaw(
                        'LOWER(name) NOT LIKE ?',
                        ['%cancel%']
                    );
                })
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

            $planners = [];

            foreach ($previous as $record) {
                $type = self::instrumentType($record);

                if (
                    isset(self::MASTER_TABLES[$type]) &&
                    !isset($planners[$type])
                ) {
                    $planners[$type] = $record;
                }
            }

            if (!$planners) {
                throw new RuntimeException(
                    'No previous calibration planner with a valid instrument type found.'
                );
            }

            /* Select previous year addendums */
            $addendums = ProcessRecord::with([
                'gridRecords' => fn($query) => $query->orderBy('id')
            ])
                ->where('process_id', self::ADDENDUM)
                ->where('created_at', '>=', $previousStart)
                ->where('created_at', '<', $cutoff)
                ->whereHas('stage', function ($query) {
                    $query->whereRaw(
                        'LOWER(name) NOT LIKE ?',
                        ['%cancel%']
                    );
                })
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->groupBy(
                    fn($record) => self::instrumentType($record)
                );

            /* Fetch existing annual planners */
            $existing = DB::table(self::RUNS)
                ->where('year', $year)
                ->get()
                ->keyBy('instrument_type');

            $stage = Stage::where('process_id', self::PLANNER)
                ->where('name', 'Opened')
                ->firstOrFail();

            $results = [];

            foreach ($planners as $type => $planner) {
                if ($existing->has($type)) {
                    $results[] = [
                        'status' => 'already_created',
                        'instrument_type' => $type,
                        'record_id' => $existing[$type]->process_record_id,
                    ];

                    continue;
                }

                $planner->load([
                    'gridRecords' => fn($query) => $query->orderBy('id')
                ]);

                $matchingAddendums = $addendums->get(
                    $type,
                    collect()
                );

                [$rows, $transfers, $stats] = self::prepareGrid(
                    $planner,
                    $matchingAddendums,
                    $type,
                    $dryRun ? $start : $now->startOfDay()
                );

                /* Prepare generation summary */
                $summary = array_merge([
                    'instrument_type' => $type,
                    'source_record_id' => $planner->id,
                    'addendum_record_ids' => $matchingAddendums
                        ->pluck('id')
                        ->all(),
                    'row_count' => count($rows),

                    'dates' => array_map(fn($row) => [
                        'row_id' => $row['row_id'],
                        'instrument_id_no' => YearlyCalibrationHelper::value(
                            $row,
                            'equipmentInstrumentId'
                        ),
                        'category' => YearlyCalibrationHelper::value(
                            $row,
                            'category'
                        ),
                        'plannedDate' => YearlyCalibrationHelper::value(
                            $row,
                            'plannedDate'
                        ),
                        'nextPlannedDate' => YearlyCalibrationHelper::value(
                            $row,
                            'nextPlannedDate'
                        ),
                        'can_create_first_child' => YearlyCalibrationHelper::value(
                            $row,
                            'can_create_first_child'
                        ),
                    ], $rows),

                ], $stats);

                if ($dryRun) {
                    $results[] = [
                        'status' => 'preview',
                        ...$summary
                    ];

                    continue;
                }

                /* Use previous planner initiator */
                $actor = User::findOrFail(
                    $planner->initiator_id
                );

                $number = ProcessRecordService::getGeneratedRecordNumber(
                    self::PLANNER
                );

                $processData = self::prepareProcessData(
                    $planner,
                    $number,
                    $now
                );

                /* Insert independent yearly planner */
                $record = ProcessRecord::create([
                    'process_id' => self::PLANNER,
                    'stage_id' => $stage->id,
                    'department_id' => $planner->department_id,
                    'initiator_id' => $planner->initiator_id,
                    'short_description' => $planner->short_description,
                    'initiation_date' => $now->format('d-M-Y H:i:s'),
                    'process_data' => $processData,
                    'attachments' => [],
                    'is_child' => false,
                    'parent_id' => null,
                    'row_id' => null,
                    'child_type' => null,
                    'equipment_id' => null,
                    'planned_month' => null,
                    'frequency' => null,
                    'master_data' => null,
                ]);

                /* Insert merged calibration grid */
                $grid = GridRecord::create([
                    'process_record_id' => $record->id,
                    'grid_data' => $rows,
                ]);

                /* Store YearlyCalibrationHelper row ownership */
                foreach (array_chunk($transfers, 500) as $chunk) {
                    DB::table(YearlyCalibrationHelper::TABLE)->insert(
                        array_map(
                            fn($transfer) => [
                                'target_record_id' => $record->id,
                                ...$transfer
                            ],
                            $chunk
                        )
                    );
                }

                /* Audit generated process record */
                UserAuditHelper::log(
                    'Process Record',
                    'Created',
                    "Yearly Calibration Planner automatically generated from record #{$planner->id}.",
                    $record->id,
                    null,
                    [
                        'process_data' => $processData
                    ],
                    ProcessRecord::class,
                    $actor->id
                );

                /* Audit generated grid */
                UserAuditHelper::log(
                    'Grid Record',
                    'Created',
                    'Annual calibration grid generated automatically.',
                    $grid->id,
                    null,
                    [
                        'process_record_id' => $record->id,
                        'grid_data' => $rows
                    ],
                    GridRecord::class,
                    $actor->id
                );

                /* Prevent duplicate annual generation */
                DB::table(self::RUNS)->insert([
                    'year' => $year,
                    'instrument_type' => $type,
                    'source_record_id' => $planner->id,
                    'process_record_id' => $record->id,
                    'created_at' => now(),
                ]);

                $results[] = [
                    'status' => 'created',
                    'record_id' => $record->id,
                    'record_number' => $number,
                    ...$summary,
                ];
            }

            return [
                'year' => $year,
                'status' => $dryRun ? 'preview' : 'completed',
                'planner_count' => count($planners),
                'unmatched_addendum_types' => $addendums
                    ->keys()
                    ->diff(array_keys($planners))
                    ->values()
                    ->all(),
                'planners' => $results,
            ];

        }, 3);

        /* Notify only committed planners */
        foreach ($result['planners'] as &$item) {
            if ($item['status'] !== 'created') {
                continue;
            }

            try {
                $record = ProcessRecord::findOrFail(
                    $item['record_id']
                );

                $actor = User::findOrFail(
                    $record->initiator_id
                );

                ActivityNotificationService::notifyCreated(
                    $record,
                    (int) $record->initiator_id,
                    $actor
                );

                $item['notification'] = 'dispatched';

            } catch (\Throwable $e) {
                report($e);

                $item['notification'] = 'failed';
            }
        }

        unset($item);

        return $result;
    }

    /* Read selected instrument type */
    private static function instrumentType(ProcessRecord $record): string
    {
        foreach ($record->process_data ?? [] as $field) {
            if (($field['key'] ?? null) === 'instrumentType') {
                return strtolower(
                    trim((string) ($field['value'] ?? ''))
                );
            }
        }

        return '';
    }

    /* Reset new workflow fields */
    private static function prepareProcessData(
        ProcessRecord $source,
        string $number,
        CarbonImmutable $now
    ): array {
        $data = $source->process_data ?? [];

        $values = [
            'recordNumber' => [
                'label' => 'Record Number',
                'value' => $number
            ],
            'dateOfInitiation' => [
                'label' => 'Date of Initiation',
                'value' => $now->format('d-M-Y H:i:s')
            ],
            'year' => [
                'label' => 'Year',
                'value' => (string) $now->year
            ],
        ];

        foreach ($data as &$field) {
            $key = $field['key'] ?? '';

            if (isset($values[$key])) {
                $field['value'] = $values[$key]['value'];

                unset($values[$key]);

                continue;
            }

            $normalized = strtolower($key);

            if (str_contains($normalized, 'attachment')) {
                $field['value'] = [];

            } elseif (
                str_contains($normalized, 'comment') ||
                str_contains($normalized, 'remark') ||
                str_contains($normalized, 'selected_department')
            ) {
                $field['value'] = null;
            }
        }

        unset($field);

        foreach ($values as $key => $value) {
            $data[] = [
                'key' => $key,
                ...$value
            ];
        }

        return $data;
    }

    /* Merge typed source grids */
    private static function prepareGrid(
        ProcessRecord $planner,
        Collection $addendums,
        string $type,
        CarbonImmutable $start
    ): array {
        $sources = collect([$planner])->concat($addendums);

        $candidates = [];
        $origins = [];
        $numericName = null;

        /* Detect main grid structure */
        foreach ($planner->gridRecords as $grid) {
            foreach ($grid->grid_data ?? [] as $row) {
                $name = is_array($row)
                    ? YearlyCalibrationHelper::value($row, 'equipmentInstrumentName')
                    : null;

                if ($name !== null && $name !== '') {
                    $numericName = is_numeric($name);

                    break 2;
                }
            }
        }

        /* Collect source instrument rows */
        foreach ($sources as $source) {
            $seenRows = [];

            foreach ($source->gridRecords as $grid) {
                foreach ($grid->grid_data ?? [] as $index => $row) {
                    if (!is_array($row)) {
                        continue;
                    }

                    $code = trim((string) (
                        YearlyCalibrationHelper::value($row, 'equipmentInstrumentId')
                        ?? YearlyCalibrationHelper::value($row, 'instrumentId')
                    ));

                    if ($code === '') {
                        continue;
                    }

                    $rowId = YearlyCalibrationHelper::rowId($row, $index);

                    if (
                        !ctype_digit($rowId) ||
                        (int) $rowId < 1 ||
                        isset($seenRows[(int) $rowId])
                    ) {
                        throw new RuntimeException(
                            "Invalid or duplicate row ID in source planner #{$source->id}, row {$rowId}."
                        );
                    }

                    $seenRows[(int) $rowId] = true;

                    $key = self::codeKey($code);

                    $origin = [
                        'source_record_id' => $source->id,
                        'source_row_id' => (int) $rowId,
                    ];

                    /* Latest source row wins */
                    $previous = $candidates[$key]['record'] ?? null;

                    if (
                        !$previous ||
                        [
                            $source->getRawOriginal('created_at'),
                            $source->id
                        ] >= [
                            $previous->getRawOriginal('created_at'),
                            $previous->id
                        ]
                    ) {
                        $candidates[$key] = [
                            'record' => $source,
                            'row' => $row,
                            'code' => $code,
                            'row_id' => $rowId,
                        ];
                    }

                    $origins[$key][] = $origin;
                }
            }
        }

        /* Fetch matching master instruments */
        $masters = [];

        foreach (
            array_chunk(array_column($candidates, 'code'), 500)
            as $chunk
        ) {
            $matched = DB::table(self::MASTER_TABLES[$type])
                ->whereIn('instrument_id_no', $chunk)
                ->get([
                    'id',
                    'instrument_id_no',
                    'disabled_status'
                ]);

            foreach ($matched as $master) {
                $masters[
                    self::codeKey($master->instrument_id_no)
                ][] = $master;
            }
        }

        /* Read actual child records */
        $children = ProcessRecord::whereIn(
            'parent_id',
            $sources->pluck('id')->all()
        )
            ->get([
                'id',
                'parent_id',
                'row_id',
                'process_id'
            ])
            ->groupBy(
                fn($child) => (string) $child->parent_id
            );

        $followups = self::followUpPlanners($planner);

        $followChildren = $followups->isEmpty()
            ? collect()
            : ProcessRecord::whereIn(
                'parent_id',
                $followups->pluck('id')->all()
            )
                ->where('process_id', '!=', self::PLANNER)
                ->get([
                    'id',
                    'parent_id',
                    'row_id'
                ]);

        $rows = [];
        $transfers = [];

        $stats = [
            'excluded_disabled' => [],
            'excluded_missing' => [],
            'duplicates_removed' => 0
        ];

        /* Read previous transfer records */
        $existingTransfers = DB::table(YearlyCalibrationHelper::TABLE)
            ->whereIn(
                'source_record_id',
                $sources->pluck('id')->all()
            )
            ->get()
            ->keyBy(
                fn($entry) => $entry->source_record_id
                    . ':' . $entry->source_row_id
            );

        foreach ($candidates as $key => $candidate) {
            $source = $candidate['record'];
            $row = $candidate['row'];
            $code = $candidate['code'];

            $stats['duplicates_removed'] += count($origins[$key]) - 1;

            $matches = $masters[$key] ?? [];

            $dbId = YearlyCalibrationHelper::value(
                $row,
                'equipmentDbId'
            );

            if (
                !$dbId &&
                $source->process_id == self::PLANNER &&
                is_numeric(
                    YearlyCalibrationHelper::value($row, 'equipmentInstrumentName')
                )
            ) {
                $dbId = YearlyCalibrationHelper::value(
                    $row,
                    'equipmentInstrumentName'
                );
            }

            if (
                count($matches) > 1 &&
                $dbId !== null &&
                $dbId !== ''
            ) {
                $matches = array_values(
                    array_filter(
                        $matches,
                        fn($master) => (string) $master->id === (string) $dbId
                    )
                );
            }

            if (count($matches) !== 1) {
                $stats['excluded_missing'][] = $code;

                continue;
            }

            $master = $matches[0];

            /* Exclude disabled master instruments */
            if (
                $master->disabled_status === null ||
                (int) $master->disabled_status !== 0
            ) {
                $stats['excluded_disabled'][] = $code;

                continue;
            }

            /* Resolve original scheduled dates */
            $isAddendum = (int) $source->process_id === self::ADDENDUM;

            $category = YearlyCalibrationHelper::category(
                YearlyCalibrationHelper::value($row, 'category')
            );

            $planned = YearlyCalibrationHelper::date(
                YearlyCalibrationHelper::value(
                    $row,
                    $isAddendum
                        ? 'calibrationNextDueDate'
                        : 'plannedDate'
                )
            );

            $storedNext = YearlyCalibrationHelper::value(
                $row,
                'nextPlannedDate'
            );

            $next = YearlyCalibrationHelper::date($storedNext);

            if (
                !$category ||
                !$planned ||
                (
                    $storedNext !== null &&
                    $storedNext !== '' &&
                    !$next
                )
            ) {
                throw new RuntimeException(
                    "Invalid calibration date/category in source #{$source->id}, instrument {$code}."
                );
            }

            $months = YearlyCalibrationHelper::months($category);

            $next ??= $planned->addMonthsNoOverflow($months);

            if (!$next->gt($planned)) {
                throw new RuntimeException(
                    "Next planned date must follow planned date in source #{$source->id}, instrument {$code}."
                );
            }

            /* Count existing calibration children */
            $localChildren = $children
                ->get((string) $source->id, collect())
                ->filter(fn($child) =>
                    (string) $child->row_id === $candidate['row_id'] &&
                    (
                        $isAddendum
                            ? (int) $child->process_id === self::ADDENDUM_CHILD
                            : (int) $child->process_id !== self::PLANNER
                    )
                );

            $count = min(2, $localChildren->count());

            /* Respect existing followup children */
            if (
                !$isAddendum &&
                $count === 1 &&
                self::hasFollowUpChild(
                    $row,
                    $next,
                    $followups,
                    $followChildren
                )
            ) {
                $count = 2;
            }

            /* Advance consumed calibration slots */
            [$planned, $next] = YearlyCalibrationHelper::advance(
                $planned,
                $next,
                $category,
                $count
            );

            /* Normalize addendum grid structure */
            if ($isAddendum) {
                $row = self::convertAddendumRow(
                    $row,
                    $master->id,
                    $numericName ?? true
                );

            } elseif (
                is_numeric(
                    YearlyCalibrationHelper::value($row, 'equipmentInstrumentName')
                )
            ) {
                $name = YearlyCalibrationHelper::value(
                    $row,
                    'equipmentInstrumentName'
                );

                $row = self::write(
                    $row,
                    'equipmentInstrumentName',
                    is_string($name)
                        ? (string) $master->id
                        : (int) $master->id
                );
            }

            /* Reset annual grid values */
            $rowId = count($rows) + 1;

            $row['row_id'] = $rowId;

            $values = [
                'equipmentDbId' => $master->id,
                'category' => $category,
                'plannedDate' => $planned->toDateString(),
                'nextPlannedDate' => $next->toDateString(),
                'calibrationDoneDate' => null,
                'nextCalibrationDoneDate' => null,
                'remark' => null,
                'is_first_child_created' => false,
                'is_second_child_created' => false,
                'child_count' => 0,
                'can_create_first_child' => $planned
                    ->subDays(30)
                    ->lte($start),
                'can_create_second_child' => false,
            ];

            foreach ($values as $field => $value) {
                $row = self::write(
                    $row,
                    $field,
                    $value
                );
            }

            $row['monthlyCalibration'] = [];
            $row['calibrationFrequencyStartDate'] = null;

            $rows[] = $row;

            /* Track source row transfers */
            foreach ($origins[$key] as $origin) {
                $originKey = $origin['source_record_id']
                    . ':' . $origin['source_row_id'];

                if ($existingTransfers->has($originKey)) {
                    throw new RuntimeException(
                        "Source row {$originKey} has already been transferred. Check the previously generated planner."
                    );
                }

                $transfers[] = [
                    ...$origin,
                    'target_row_id' => $rowId,
                    'instrument_code' => $code,
                    'category' => $category,
                    'planned_date' => $planned->toDateString(),
                    'next_planned_date' => $next->toDateString(),
                ];
            }
        }

        return [
            $rows,
            $transfers,
            $stats
        ];
    }

    /* Convert addendum field names */
    private static function convertAddendumRow(
        array $row,
        int $masterId,
        bool $numericName
    ): array {
        $converted = [];

        $converted = self::write(
            $converted,
            'equipmentInstrumentName',
            $numericName
                ? $masterId
                : (
                    YearlyCalibrationHelper::value($row, 'instrumentName')
                    ?? YearlyCalibrationHelper::value($row, 'equipmentName')
                ),
            'Equipment / Instrument Name'
        );

        foreach (
            [
                'equipmentName',
                'make',
                'location',
                'leastCount',
                'accuracy'
            ] as $field
        ) {
            if (array_key_exists($field, $row)) {
                $converted[$field] = $row[$field];
            }
        }

        foreach (self::FIELD_MAP as $target => [$source, $label]) {
            $converted = self::write(
                $converted,
                $target,
                YearlyCalibrationHelper::value($row, $source),
                $label
            );
        }

        return $converted;
    }

    /* Find existing planner followups */
    private static function followUpPlanners(
        ProcessRecord $planner
    ): Collection {
        $found = collect();

        $parents = [$planner->id];

        while ($parents) {
            $records = ProcessRecord::with('gridRecords')
                ->whereIn('parent_id', $parents)
                ->where('process_id', self::PLANNER)
                ->whereNotIn(
                    'id',
                    $found->pluck('id')->push($planner->id)->all()
                )
                ->get();

            $found = $found->concat($records);

            $parents = $records->pluck('id')->all();
        }

        return $found;
    }

    /* Match existing followup slot */
    private static function hasFollowUpChild(
        array $row,
        CarbonImmutable $next,
        Collection $followups,
        Collection $children
    ): bool {
        $code = YearlyCalibrationHelper::value(
            $row,
            'equipmentInstrumentId'
        );

        foreach ($followups as $planner) {
            foreach ($planner->gridRecords as $grid) {
                foreach ($grid->grid_data ?? [] as $index => $followRow) {
                    if (
                        !is_array($followRow) ||
                        YearlyCalibrationHelper::value(
                            $followRow,
                            'equipmentInstrumentId'
                        ) !== $code
                    ) {
                        continue;
                    }

                    if (
                        YearlyCalibrationHelper::date(
                            YearlyCalibrationHelper::value($followRow, 'plannedDate')
                        )?->toDateString() !== $next->toDateString()
                    ) {
                        continue;
                    }

                    $rowId = YearlyCalibrationHelper::rowId(
                        $followRow,
                        $index
                    );

                    return $children->contains(
                        fn($child) =>
                            (string) $child->parent_id === (string) $planner->id &&
                            (string) $child->row_id === $rowId
                    );
                }
            }
        }

        return false;
    }

    /* Normalize instrument identification */
    private static function codeKey(string $code): string
    {
        return strtolower(trim($code));
    }

    /* Preserve wrapped grid fields */
    private static function write(
        array $row,
        string $key,
        $value,
        ?string $label = null
    ): array {
        $field = is_array($row[$key] ?? null)
            ? $row[$key]
            : [
                'key' => $key,
                'label' => $label ?? $key
            ];

        $field['value'] = $value;

        $row[$key] = $field;

        return $row;
    }
}