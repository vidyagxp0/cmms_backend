<?php

namespace App\Helpers;

use App\Models\ProcessRecord;
use Carbon\Carbon;

class CalibrationManagementNextDateHelper
{
    /* Format used when saving dates in process_data */
    private const DATE_FORMAT = 'd/m/Y';

    public static function applyNextCalibrationDate(
        array $processData,
        $parentId,
        $rowId,
        array $baseDateKeys = ['plannedDate'],
        ?callable $calculator = null
    ): array {
        if (empty($parentId) || $rowId === null || $rowId === '') {
            return $processData;
        }

        $parent = ProcessRecord::with('gridRecords')->find($parentId);

        if (!$parent) {
            return $processData;
        }

        $childRowId = trim((string) $rowId);
        $baseDate = null;
        $category = null;

        /* find the planner row with the same row_id */
        foreach ($parent->gridRecords as $parentGrid) {
            $rows = self::flattenRows(self::decodeGrid($parentGrid->grid_data));

            foreach ($rows as $index => $row) {
                $parentRowId = self::readField($row, 'row_id');

                if ($parentRowId === null || $parentRowId === '') {
                    $parentRowId = $index + 1;
                }

                if (trim((string) $parentRowId) !== $childRowId) {
                    continue;
                }

                $baseDate = self::readFirstField($row, $baseDateKeys);
                $category = self::readFirstField($row, ['category', 'instrumentCategory']);

                break 2;
            }
        }

        if ($baseDate === null || trim((string) $baseDate) === '') {
            return $processData;
        }

        /* category fallback: the child's own process_data */
        if ($category === null || trim((string) $category) === '') {
            foreach ($processData as $field) {
                if (is_array($field) && ($field['key'] ?? null) === 'category') {
                    $category = $field['value'] ?? null;
                    break;
                }
            }
        }

        $next = null;

        /* custom calculation (e.g. the addendum service's own calculator) */
        if ($calculator !== null) {
            try {
                $next = self::toCarbon($calculator($baseDate, $category));
            } catch (\Throwable $e) {
                $next = null;
            }
        }

        /* built-in calculation */
        if ($next === null) {
            $months = self::intervalMonths($category);
            $base = self::toCarbon($baseDate);

            if ($months === null || $base === null) {
                return $processData;
            }

            $next = $base->copy()->addMonthsNoOverflow($months);
        }

        return self::setProcessField(
            $processData,
            'nextCalibrationDate',
            'Calibration Next Due Date',
            $next->format(self::DATE_FORMAT)
        );
    }

    /* Set previousCalibrationDate (Calibration Done Date) in process_data, used on QA verification */
    public static function updatePreviousCalibrationDate(
        ProcessRecord $processRecord,
        string $doneDate
    ): void {
        $processData = $processRecord->process_data;

        if (is_string($processData)) {
            $processData = json_decode($processData, true);
        }

        if (!is_array($processData)) {
            $processData = [];
        }

        $oldDate = null;

        foreach ($processData as $field) {
            if (is_array($field) && ($field['key'] ?? null) === 'previousCalibrationDate') {
                $oldDate = $field['value'] ?? null;
                break;
            }
        }

        if ($oldDate === $doneDate) {
            return;
        }

        $processData = self::setProcessField(
            $processData,
            'previousCalibrationDate',
            'Calibration Done Date',
            $doneDate
        );

        $processRecord->process_data = $processData;
        $processRecord->save();

        UserAuditHelper::log(
            'Process Record',
            'Updated',
            'Calibration done date updated on QA verification.',
            $processRecord->id,
            [
                'process_data' => [
                    [
                        'key' => 'previousCalibrationDate',
                        'label' => 'Calibration Done Date',
                        'value' => $oldDate,
                    ],
                ],
            ],
            [
                'process_data' => [
                    [
                        'key' => 'previousCalibrationDate',
                        'label' => 'Calibration Done Date',
                        'value' => $doneDate,
                    ],
                ],
            ],
            ProcessRecord::class
        );
    }

    /* update the value of a process_data key, or append it when missing */
    private static function setProcessField(
        array $processData,
        string $key,
        string $label,
        $value
    ): array {
        foreach ($processData as $index => $field) {
            if (is_array($field) && ($field['key'] ?? null) === $key) {
                $processData[$index]['value'] = $value;
                $processData[$index]['label'] = $field['label'] ?? $label;

                return $processData;
            }
        }

        $processData[] = [
            'key' => $key,
            'label' => $label,
            'value' => $value,
        ];

        return $processData;
    }

    /* category -> months (null when the category is unknown) */
    private static function intervalMonths($category): ?int
    {
        if (is_array($category)) {
            $category = $category['value'] ?? $category['name'] ?? null;
        }

        $text = preg_replace('/[^a-z]/', '', strtolower(trim((string) $category)));

        if (in_array($text, ['nc', 'noncritical'], true)) {
            return 12;
        }

        if (in_array($text, ['c', 'critical'], true)) {
            return 6;
        }

        if (in_array($text, ['i', 'ind', 'indicative'], true)) {
            return 24;
        }

        return null;
    }

    /* Y-m-d, d/m/Y, d-m-Y (optional time) or a date object -> Carbon */
    private static function toCarbon($value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::create(
                (int) $value->format('Y'),
                (int) $value->format('n'),
                (int) $value->format('j'),
                0,
                0,
                0,
                'Asia/Kolkata'
            );
        }

        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $text, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})/', $text, $m)) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        if (!checkdate($month, $day, $year)) {
            return null;
        }

        return Carbon::create($year, $month, $day, 0, 0, 0, 'Asia/Kolkata');
    }

    private static function decodeGrid($value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    /* planner grid may be a flat row list or named groups that hold "rows" */
    private static function flattenRows(array $gridData): array
    {
        $rows = [];

        foreach ($gridData as $item) {
            if (!is_array($item)) {
                continue;
            }

            if (isset($item['rows']) && is_array($item['rows'])) {
                foreach ($item['rows'] as $row) {
                    if (is_array($row)) {
                        $rows[] = $row;
                    }
                }

                continue;
            }

            $rows[] = $item;
        }

        return $rows;
    }

    /* first non-empty value among several possible field names */
    private static function readFirstField(array $row, array $keys)
    {
        foreach ($keys as $key) {
            $value = self::readField($row, $key);

            if ($value !== null && trim((string) $value) !== '') {
                return $value;
            }
        }

        return null;
    }

    /* read a grid field ignoring key case, unwrapping {key,label,value} */
    private static function readField(array $row, string $key)
    {
        foreach ($row as $rowKey => $field) {
            if (strtolower((string) $rowKey) !== strtolower($key)) {
                continue;
            }

            while (is_array($field)) {
                $field = $field['value'] ?? null;
            }

            return $field;
        }

        return null;
    }
}