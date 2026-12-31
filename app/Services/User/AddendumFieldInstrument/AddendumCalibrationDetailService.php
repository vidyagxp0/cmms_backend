<?php

namespace App\Services\User\AddendumFieldInstrument;

use App\Helpers\MasterHelper;
use App\Helpers\ResponseHelper;
use App\Helpers\YearlyCalibrationHelper;
use App\Models\ProcessRecord;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AddendumCalibrationDetailService
{
    private const PLANNER_PROCESS_ID = 3;
    private const MANAGEMENT_PROCESS_ID = 4;
    private const QA_VERIFIED_ACTIVITY_ID = 27;

    /* Fetch planner with refreshed calibration dates */
    public static function getAddendumCalibrationPlannerRecord($id)
    {
        try {
            $planner = ProcessRecord::with([
                'process',
                'stage',
                'department',
                'initiator',
                'gridRecords',
                'checklistRecords',
            ])->where('process_id', self::PLANNER_PROCESS_ID)
                ->findOrFail($id);

            self::refreshPlannerDates($planner);

            /* Fetch selected disabled instruments */
            $planner->setAttribute(
                'disabled_instruments',
                MasterHelper::getDisabledInstruments($planner)
            );

            return ResponseHelper::success(
                $planner,
                'Process record fetched successfully.'
            );
        } catch (ModelNotFoundException $e) {
            return ResponseHelper::error(
                'Process record not found.',
                404
            );
        } catch (\Throwable $e) {
            return ResponseHelper::error($e->getMessage(), 500);
        }
    }

    /* Refresh parent planner dates */
    public static function syncPlannerDates($id): void
    {
        $planner = ProcessRecord::with('gridRecords')
            ->where('process_id', self::PLANNER_PROCESS_ID)
            ->find($id);

        if ($planner) {
            self::refreshPlannerDates($planner);
        }
    }

    /* Refresh grid dates and child creation flags */
    private static function refreshPlannerDates(ProcessRecord $planner): void
    {
        $children = self::findCalibrationChildren($planner->id);
        $qaDates = self::findQaDates($children->pluck('id')->all());

        $rollover = YearlyCalibrationHelper::metadata($planner->id);

        foreach ($planner->gridRecords as $gridRecord) {
            $original = self::decodeGridData($gridRecord->grid_data);

            if (empty($original)) {
                continue;
            }

            $rows = $original;

            foreach ($rows as $index => $row) {
                if (!is_array($row)) {
                    continue;
                }

                $rows[$index] = self::buildGridRow(
                    $row,
                    $index,
                    $children,
                    $qaDates
                );

                /* Prevent transferred child creation */
                if (YearlyCalibrationHelper::isTransferred($row, $rollover['source'][self::resolveRowId($row, $index)] ?? null)) {
                    $rows[$index] = self::writeGridValue($rows[$index], 'can_create_first_child', false);
                    $rows[$index] = self::writeGridValue($rows[$index], 'can_create_second_child', false);
                }
            }

            if ($rows !== $original) {
                self::storeGridData($gridRecord->id, $rows);
            }

            $gridRecord->setAttribute('grid_data', $rows);
        }

        $planner->setAttribute(
            'child_records',
            self::summarizeChildren($children, $qaDates)
        );

        $planner->setAttribute(
            'qa_verification_rows',
            self::buildQaVerificationRows($children, $qaDates)
        );
    }

    /* Prepare calibration dates and child flags */
    private static function buildGridRow(
        array $row,
        $index,
        Collection $children,
        array $qaDates
    ): array {
        $rowId = (string) self::resolveRowId($row, $index);

        $dueDate = self::parsePlannerDate(
            self::readGridValue($row, 'calibrationNextDueDate')
        );

        $rowChildren = self::sortChildren(
            $children->filter(
                fn($child) => (string) $child->row_id === $rowId
            )
        );

        $firstChild = $rowChildren->first();
        $secondChild = $rowChildren->get(1);
        $firstCreated = $firstChild !== null;
        $secondCreated = $secondChild !== null;

        /* Calculate next calibration cycle */
        $months = self::resolveCategoryMonths(
            self::readGridValue($row, 'category')
        );
        $nextDueDate = ($dueDate && $months)
            ? $dueDate->copy()->addMonthsNoOverflow($months)
            : null;

        /* Populate calibration verification dates */
        $row = self::writeGridValue($row, 'calibrationDoneDate', self::qaDateOf($firstChild, $qaDates));
        $row = self::writeGridValue($row, 'nextPlannedDate', $nextDueDate?->toDateString());
        $row = self::writeGridValue($row, 'nextCalibrationDoneDate', self::qaDateOf($secondChild, $qaDates));

        /* Set sequential child flags */
        $row = self::writeGridValue($row, 'is_first_child_created', $firstCreated);
        $row = self::writeGridValue($row, 'is_second_child_created', $secondCreated);
        $row = self::writeGridValue($row, 'child_count', (int) $firstCreated + (int) $secondCreated);
        $row = self::writeGridValue($row, 'can_create_first_child', !$firstCreated && self::isWithinCreateWindow($dueDate));

        return self::writeGridValue(
            $row,
            'can_create_second_child',
            $firstCreated && !$secondCreated && self::isWithinCreateWindow($nextDueDate)
        );
    }

    /* Allow overdue child creation */
    private static function isWithinCreateWindow(
        ?Carbon $date,
        int $days = 30
    ): bool {
        return $date !== null &&
            $date->copy()->subDays($days)->lte(Carbon::today('Asia/Kolkata'));
    }

    /* Fetch Addendum Calibration Management children */
    private static function findCalibrationChildren($parentId): Collection
    {
        return ProcessRecord::with('stage')
            ->where('parent_id', $parentId)
            ->where('process_id', self::MANAGEMENT_PROCESS_ID)
            ->get();
    }

    /* Fetch QA verification history */
    private static function findQaDates(array $recordIds): array
    {
        if (empty($recordIds)) {
            return [];
        }

        $dates = [];

        $rows = DB::table('record_activity_histories')
            ->whereIn('process_record_id', $recordIds)
            ->where('activity_id', self::QA_VERIFIED_ACTIVITY_ID)
            ->whereNotNull('performed_at')
            ->orderBy('performed_at')
            ->get([
                'process_record_id',
                'performed_at',
            ]);

        foreach ($rows as $row) {
            $dates[$row->process_record_id][] = (string) $row->performed_at;
        }

        return $dates;
    }

    /* Get latest QA verification date */
    private static function qaDateOf($child, array $qaDates): ?string
    {
        $entries = $child ? ($qaDates[$child->id] ?? []) : [];

        return $entries
            ? Carbon::parse(max($entries))->toDateString()
            : null;
    }

    /* Sort children by initiation date */
    private static function sortChildren(Collection $children): Collection
    {
        return $children->sort(
            fn($a, $b) => [
                self::initiatedAt($a),
                $a->id,
            ] <=> [
                self::initiatedAt($b),
                $b->id,
            ]
        )->values();
    }

    private static function initiatedAt($child): string
    {
        return (string) (
            $child->getRawOriginal('initiation_date')
            ?? $child->created_at
        );
    }

    /* Prepare child record details */
    private static function summarizeChildren(
        Collection $children,
        array $qaDates
    ): array {
        return self::sortChildren($children)->map(fn($child) => [
            'id' => $child->id,
            'row_id' => $child->row_id,
            'record_number' => self::readRecordNumber($child),
            'stage' => $child->stage?->name,
            'initiation_date' => $child->initiation_date,
            'qa_verified_on' => self::qaDateOf($child, $qaDates),
        ])->all();
    }

    /* Prepare row-wise QA verification details */
    private static function buildQaVerificationRows(
        Collection $children,
        array $qaDates
    ): array {
        return $children
            ->groupBy(fn($child) => (string) $child->row_id)
            ->sortBy(fn($group, $rowId) => (int) $rowId)
            ->map(function (Collection $group, $rowId) use ($qaDates) {
                $items = self::sortChildren($group)
                    ->map(function ($child) use ($qaDates) {
                        $entries = $qaDates[$child->id] ?? [];
                        $latest = $entries ? max($entries) : null;

                        return [
                            'id' => $child->id,
                            'record_number' => self::readRecordNumber($child),
                            'stage' => $child->stage?->name,
                            'initiation_date' => $child->initiation_date,
                            'qa_verified_on' => self::qaDateOf($child, $qaDates),
                            'qa_verified_at' => $latest,
                            'qa_verification_history' => $entries,
                        ];
                    })->values();

                return [
                    'row_id' => $rowId,
                    'total_records' => $items->count(),
                    'verified_records' => $items
                        ->whereNotNull('qa_verified_at')->count(),
                    'records' => $items->all(),
                ];
            })
            ->values()
            ->all();
    }

    /* Get record number from process data */
    private static function readRecordNumber($record): ?string
    {
        foreach (self::decodeGridData($record->process_data) as $field) {
            if (
                is_array($field) &&
                ($field['key'] ?? null) === 'recordNumber'
            ) {
                return $field['value'] ?? null;
            }
        }

        return null;
    }

    /* Resolve calibration frequency from category */
    private static function resolveCategoryMonths($category): ?int
    {
        $category = strtolower(
            preg_replace('/[^a-z]/i', '', (string) $category)
        );

        return match ($category) {
            'c', 'critical' => 6,
            'nc', 'noncritical' => 12,
            'i', 'indicative' => 24,
            default => null,
        };
    }

    /* Calculate next calibration due date */
    public static function calculateNextDueDate(
        $date,
        $category
    ): ?string {
        $plannedDate = self::parsePlannerDate($date);
        $months = self::resolveCategoryMonths($category);

        if (!$plannedDate || !$months) {
            return null;
        }

        return $plannedDate->copy()
            ->addMonthsNoOverflow($months)
            ->toDateString();
    }

    /* Support DD/MM/YYYY and YYYY-MM-DD formats */
    private static function parsePlannerDate($value): ?Carbon
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $value = trim((string) $value);

        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y'] as $format) {
            try {
                $date = Carbon::createFromFormat(
                    '!' . $format,
                    $value,
                    'Asia/Kolkata'
                );

                if ($date && $date->format($format) === $value) {
                    return $date->startOfDay();
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return null;
    }

    /* Resolve row ID with index fallback */
    private static function resolveRowId(array $row, $index)
    {
        $value = self::readGridValue($row, 'row_id');

        return ($value === null || $value === '')
            ? ($index + 1)
            : $value;
    }

    /* Update grid data */
    private static function storeGridData($gridRecordId, array $rows): void
    {
        DB::table('grid_records')
            ->where('id', $gridRecordId)
            ->update([
                'grid_data' => json_encode(
                    $rows,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ),
                'updated_at' => now(),
            ]);
    }

    private static function decodeGridData($value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    /* Read nested grid field value */
    private static function readGridValue(array $row, string $key)
    {
        $value = $row[$key] ?? null;

        while (is_array($value)) {
            $value = $value['value'] ?? null;
        }

        return $value;
    }

    /* Update grid field without changing its structure */
    private static function writeGridValue(
        array $row,
        string $key,
        $value
    ): array {
        $field = isset($row[$key]) && is_array($row[$key])
            ? $row[$key]
            : ['key' => $key, 'label' => $key];

        $field['value'] = $value;
        $row[$key] = $field;

        return $row;
    }
}