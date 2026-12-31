<?php

namespace App\Services\Automation;

use App\Helpers\UserAuditHelper;
use App\Models\GridRecord;
use App\Models\Process;
use App\Models\ProcessRecord;
use App\Models\Stage;
use App\Models\User;
use App\Services\Notification\ActivityNotificationService;
use App\Services\User\ProcessRecordService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class YearlyPreventivePlannerService
{
    private const PLANNER = 7;
    private const ADDENDUM = 9;
    private const TIMEZONE = 'Asia/Kolkata';
    private const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

    public static function generate(int $year, bool $dryRun = false): array
    {
        $now = CarbonImmutable::now(self::TIMEZONE);

        if (!$dryRun && $year !== $now->year) {
            throw new RuntimeException('Only the current year can be generated.');
        }

        $result = DB::transaction(function () use ($year, $dryRun, $now) {
            /* Lock yearly generation */
            Process::whereKey(self::PLANNER)->lockForUpdate()->firstOrFail();

            $existing = DB::table('yearly_preventive_planner_runs')->where('year', $year)->first();

            if ($existing) {
                return ['status' => 'already_created', 'year' => $year, 'record_id' => $existing->process_record_id];
            }

            $start = CarbonImmutable::create($year, 1, 1, 0, 0, 0, self::TIMEZONE);
            $yearStart = $start->utc()->toDateTimeString();
            $previousStart = $start->subYear()->utc()->toDateTimeString();

            /* Fetch latest planner */
            $planner = ProcessRecord::with(['gridRecords' => fn ($q) => $q->orderBy('id')])
                ->where('process_id', self::PLANNER)
                ->where('created_at', '<', $yearStart)
                ->whereHas('stage', fn ($q) => $q->whereRaw('LOWER(name) NOT LIKE ?', ['%cancel%']))
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();

            if (!$planner) {
                throw new RuntimeException('No previous preventive planner found.');
            }

            /* Fetch previous addendums */
            $addendums = ProcessRecord::with(['gridRecords' => fn ($q) => $q->orderBy('id')])
                ->where('process_id', self::ADDENDUM)
                ->where('created_at', '>=', $previousStart)
                ->where('created_at', '<', $yearStart)
                ->whereHas('stage', fn ($q) => $q->whereRaw('LOWER(name) NOT LIKE ?', ['%cancel%']))
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();

            [$gridData, $stats] = self::prepareGrid($planner, $addendums, $year);

            if (!$gridData) {
                throw new RuntimeException('No active equipment found for the new planner.');
            }

            $summary = array_merge([
                'year' => $year,
                'source_record_id' => $planner->id,
                'addendum_count' => $addendums->count(),
                'grid_count' => count($gridData),
            ], $stats);

            if ($dryRun) {
                return array_merge(['status' => 'preview'], $summary);
            }

            /* Resolve opened stage */
            $stage = Stage::where('process_id', self::PLANNER)->where('name', 'Opened')->firstOrFail();

            /* Resolve system actor */
            $actor = User::findOrFail($planner->initiator_id);

            $recordNumber = ProcessRecordService::getGeneratedRecordNumber(self::PLANNER);
            $processData = self::prepareProcessData($planner->process_data ?? [], $recordNumber, $now);

            /* Create fresh planner */
            $record = ProcessRecord::create([
                'process_id' => self::PLANNER,
                'stage_id' => $stage->id,
                'department_id' => $planner->department_id,
                'initiator_id' => $planner->initiator_id,
                'short_description' => $planner->short_description,
                'initiation_date' => $now->format('d-M-Y H:i:s'),
                'process_data' => $processData,
                'attachments' => [],
                'is_child' => 0,
                'parent_id' => null,
                'row_id' => null,
                'planned_month' => null,
                'child_type' => null,
                'equipment_id' => null,
                'frequency' => null,
                'master_data' => null,
            ]);

            /* Create merged grid */
            $grid = GridRecord::create([
                'process_record_id' => $record->id,
                'grid_data' => $gridData,
                'week_dates_data' => [],
            ]);

            /* Audit planner creation */
            UserAuditHelper::log(
                'Process Record',
                'Created',
                "Yearly planner automatically generated from record #{$planner->id}.",
                $record->id,
                null,
                ['process_data' => $processData],
                ProcessRecord::class,
                $actor->id
            );

            /* Audit grid creation */
            UserAuditHelper::log(
                'Grid Record',
                'Created',
                'Annual planner grid generated automatically.',
                $grid->id,
                null,
                ['process_record_id' => $record->id, 'grid_data' => $gridData],
                GridRecord::class,
                $actor->id
            );

            /* Track completed generation */
            DB::table('yearly_preventive_planner_runs')->insert([
                'year' => $year,
                'source_record_id' => $planner->id,
                'process_record_id' => $record->id,
                'created_at' => now(),
            ]);

            return array_merge([
                'status' => 'created',
                'record_id' => $record->id,
                'record_number' => $recordNumber,
            ], $summary);
        }, 3);

        /* Notify after commit */
        if ($result['status'] === 'created') {
            try {
                $record = ProcessRecord::findOrFail($result['record_id']);
                $actor = User::findOrFail($record->initiator_id);

                ActivityNotificationService::notifyCreated(
                    $record,
                    (int) $record->initiator_id,
                    $actor
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $result;
    }

    /* Reset workflow fields */
    private static function prepareProcessData(array $data, string $number, CarbonImmutable $now): array
    {
        $values = [
            'recordNumber' => ['label' => 'Record Number', 'value' => $number],
            'dateOfInitiation' => ['label' => 'Date of Initiation', 'value' => $now->format('d-M-Y H:i:s')],
            'year' => ['label' => 'Year', 'value' => (string) $now->year],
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

        foreach ($values as $key => $field) {
            $data[] = ['key' => $key, ...$field];
        }

        return $data;
    }

    /* Merge latest equipment rows */
    private static function prepareGrid(ProcessRecord $planner, $addendums, int $year): array
    {
        $rows = [];
        $stats = ['duplicates_removed' => 0, 'disabled_removed' => 0, 'missing_removed' => 0];

        foreach (collect([$planner])->concat($addendums) as $record) {
            foreach ($record->gridRecords as $grid) {
                foreach ($grid->grid_data ?? [] as $index => $row) {
                    $code = trim((string) ($row['equipmentInstrumentId']['value'] ?? ''));

                    if ($code === '') {
                        $stats['missing_removed']++;
                        continue;
                    }

                    $key = self::equipmentKey($code);
                    $priority = [$record->getRawOriginal('created_at'), $record->id, $grid->id, $index];

                    if (isset($rows[$key])) {
                        $stats['duplicates_removed']++;

                        if ($priority <= $rows[$key]['priority']) {
                            continue;
                        }
                    }

                    $rows[$key] = ['code' => $code, 'row' => $row, 'priority' => $priority];
                }
            }
        }

        /* Fetch equipment status */
        $masters = collect();

        foreach (array_chunk(array_column($rows, 'code'), 1000) as $codes) {
            $masters = $masters->concat(
                DB::table('equipment_masters')
                    ->whereIn('equipment_id_no', $codes)
                    ->get(['id', 'equipment_id_no', 'disabled_status'])
            );
        }

        $masters = $masters->groupBy(fn ($master) => self::equipmentKey($master->equipment_id_no));
        $result = [];

        foreach ($rows as $key => $entry) {
            $row = $entry['row'];
            $matches = $masters->get($key, collect());
            $dbId = $row['equipmentDbId']['value'] ?? null;

            $master = $dbId !== null && $dbId !== ''
                ? $matches->first(fn ($item) => (string) $item->id === (string) $dbId)
                : ($matches->count() === 1 ? $matches->first() : null);

            if (!$master) {
                $stats['missing_removed']++;
                continue;
            }

            if (!in_array($master->disabled_status, [0, '0', false], true)) {
                $stats['disabled_removed']++;
                continue;
            }

            /* Reset annual dates */
            foreach (self::MONTHS as $month) {
                $planned = $month . '_planned';
                $executed = $month . '_executed';

                $row[$planned]['value'] = self::replaceYear($row[$planned]['value'] ?? null, $year);
                $row[$planned]['key'] ??= $planned;
                $row[$planned]['label'] ??= $planned;

                $row[$executed]['value'] = null;
                $row[$executed]['key'] ??= $executed;
                $row[$executed]['label'] ??= $executed;
            }

            foreach (['previousPreventiveDate', 'nextPreventiveDate', 'remark'] as $keyToClear) {
                if (isset($row[$keyToClear]) && is_array($row[$keyToClear])) {
                    $row[$keyToClear]['value'] = null;
                }
            }

            unset($row['_rowId'], $row['headerWeekDates'], $row['allow_child_creation'], $row['eligible_months']);
            $row['row_id'] = count($result) + 1;
            $result[] = $row;
        }

        return [$result, $stats];
    }

    /* Normalize equipment identity */
    private static function equipmentKey(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    /* Preserve month and day */
    private static function replaceYear($value, int $year): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $matches)) {
            throw new RuntimeException('Invalid planned date: expected YYYY-MM-DD.');
        }

        $month = (int) $matches[2];
        $day = (int) $matches[3];

        if (!checkdate($month, $day, (int) $matches[1])) {
            throw new RuntimeException("Invalid planned date: {$value}.");
        }

        $lastDay = CarbonImmutable::create($year, $month, 1)->daysInMonth;

        return sprintf('%04d-%02d-%02d', $year, $month, min($day, $lastDay));
    }
}
