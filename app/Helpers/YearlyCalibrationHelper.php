<?php

namespace App\Helpers;

use App\Models\Process;
use App\Models\ProcessRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class YearlyCalibrationHelper
{
    public const TABLE = 'yearly_calibration_rollover_rows';

    /* Read stored field value */
    public static function value(array $row, string $key)
    {
        $value = $row[$key] ?? null;

        while (is_array($value)) {
            $value = $value['value'] ?? null;
        }

        return $value;
    }

    /* Resolve stable row ID */
    public static function rowId(array $row, $index): string
    {
        $value = self::value($row, 'row_id');

        return (string) (
            ($value === null || $value === '')
                ? ($index + 1)
                : $value
        );
    }

    /* Normalize supported date formats */
    public static function date($value): ?CarbonImmutable
    {
        if (!is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd-M-Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat(
                    '!' . $format,
                    $value,
                    'Asia/Kolkata'
                );

                if ($date && $date->format($format) === $value) {
                    return $date;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return null;
    }

    /* Normalize calibration category */
    public static function category($value): ?string
    {
        $text = strtolower(
            preg_replace('/[^a-z]/i', '', (string) $value)
        );

        return match ($text) {
            'c', 'critical' => 'C',
            'nc', 'noncritical' => 'NC',
            'i', 'ind', 'indicative' => 'I',
            default => null,
        };
    }

    /* Resolve calibration frequency */
    public static function months(string $category): int
    {
        return match ($category) {
            'C' => 6,
            'NC' => 12,
            'I' => 24,
        };
    }

    /* Advance created child cycles */
    public static function advance(
        CarbonImmutable $planned,
        CarbonImmutable $next,
        string $category,
        int $createdChildren
    ): array {
        if ($createdChildren <= 0) {
            return [$planned, $next];
        }

        $months = self::months($category);

        $planned = $createdChildren === 1
            ? $next
            : $next->addMonthsNoOverflow($months);

        return [
            $planned,
            $planned->addMonthsNoOverflow($months)
        ];
    }

    /* Read rollover metadata once */
    public static function metadata(int $recordId): array
    {
        return [
            'source' => DB::table(self::TABLE)
                ->where('source_record_id', $recordId)
                ->get()
                ->keyBy('source_row_id')
                ->all(),

            'target' => DB::table(self::TABLE)
                ->where('target_record_id', $recordId)
                ->get()
                ->keyBy('target_row_id')
                ->all(),
        ];
    }

    /* Match transferred instrument row */
    public static function isTransferred(array $row, $metadata): bool
    {
        $code = self::value($row, 'equipmentInstrumentId')
            ?? self::value($row, 'instrumentId');

        return $metadata !== null &&
            strcasecmp(
                trim((string) $code),
                $metadata->instrument_code
            ) === 0;
    }

    /* Preserve original annual dates */
    public static function preservedNextDate(
        array $row,
        $metadata
    ): ?CarbonImmutable {
        if (
            !$metadata ||
            strcasecmp(
                trim((string) self::value($row, 'equipmentInstrumentId')),
                $metadata->instrument_code
            ) !== 0 ||
            self::category(self::value($row, 'category')) !== $metadata->category ||
            self::date(self::value($row, 'plannedDate'))?->toDateString() !== $metadata->planned_date
        ) {
            return null;
        }

        return self::date($metadata->next_planned_date);
    }

    /* Guard transferred calibration rows */
    public static function childCreationError($parentId, $rowId): ?string
    {
        if (
            empty($parentId) ||
            $rowId === null ||
            $rowId === ''
        ) {
            return null;
        }

        /* Serialize rollover and creation */
        Process::whereKey(1)->lockForUpdate()->firstOrFail();

        $transfer = DB::table(self::TABLE)
            ->where('source_record_id', $parentId)
            ->where('source_row_id', $rowId)
            ->lockForUpdate()
            ->first();

        $metadata = DB::table(self::TABLE)
            ->where('target_record_id', $parentId)
            ->where('target_row_id', $rowId)
            ->lockForUpdate()
            ->first();

        if (!$metadata && !$transfer) {
            return null;
        }

        $parent = ProcessRecord::with('gridRecords')
            ->findOrFail($parentId);

        foreach ($parent->gridRecords as $grid) {
            foreach (($grid->grid_data ?? []) as $index => $row) {
                if (
                    !is_array($row) ||
                    self::rowId($row, $index) !== (string) $rowId
                ) {
                    continue;
                }

                if (self::isTransferred($row, $transfer)) {
                    return "Create the next calibration child from planner #{$transfer->target_record_id}, row {$transfer->target_row_id}.";
                }

                if (!$metadata) {
                    return null;
                }

                $children = ProcessRecord::where('parent_id', $parentId)
                    ->where('process_id', '!=', $parent->process_id)
                    ->where('row_id', $rowId)
                    ->lockForUpdate()
                    ->get(['id']);

                if ($children->count() >= 2) {
                    return 'Maximum two calibration children are allowed.';
                }

                $planned = self::date(
                    self::value($row, 'plannedDate')
                );

                $category = self::category(
                    self::value($row, 'category')
                );

                $next = self::preservedNextDate($row, $metadata)
                    ?? (
                        $planned && $category
                            ? $planned->addMonthsNoOverflow(
                                self::months($category)
                            )
                            : null
                    );

                $due = $children->isEmpty() ? $planned : $next;

                if (
                    !$due ||
                    $due->subDays(30)->gt(
                        CarbonImmutable::today('Asia/Kolkata')
                    )
                ) {
                    return 'Calibration child creation window is not open.';
                }

                return null;
            }
        }

        return 'Calibration planner row not found.';
    }
}