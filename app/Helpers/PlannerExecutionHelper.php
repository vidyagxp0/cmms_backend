<?php

namespace App\Helpers;

use App\Models\ProcessRecord;
use App\Models\GridRecord;
use RuntimeException;

class PlannerExecutionHelper
{
    private const MONTHS = [
        'jan', 'feb', 'mar', 'apr', 'may', 'jun',
        'jul', 'aug', 'sep', 'oct', 'nov', 'dec',
    ];

    /* Update parent planner executed date */
    public static function updateExecutedDate(
        ProcessRecord $record,
        ?string $executedDate = null
    ): void {
        /* Skip standalone records */
        if ((int) $record->is_child !== 1) {
            return;
        }

        $month = strtolower(trim((string) $record->planned_month));
        $executedDate = $executedDate ?? now()->format('Y-m-d');

        /* Validate child record details */
        if (
            !$record->parent_id ||
            !$record->row_id ||
            !in_array($month, self::MONTHS, true)
        ) {
            throw new RuntimeException(
                'Invalid parent record, row ID or planned month.'
            );
        }

        $key = $month . '_executed';
        $matches = [];

        /* Fetch parent grid records */
        $gridRecords = GridRecord::where('process_record_id', $record->parent_id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($gridRecords as $gridRecord) {
            $gridData = $gridRecord->grid_data;

            if (is_string($gridData)) {
                $gridData = json_decode($gridData, true, 512, JSON_THROW_ON_ERROR);
            }

            if (!is_array($gridData)) {
                throw new RuntimeException('Invalid parent grid data.');
            }

            /* Find matching grid row */
            foreach ($gridData as $index => $row) {
                if (!is_array($row)) {
                    continue;
                }

                $rowId = $row['row_id'] ?? null;

                if (is_array($rowId)) {
                    $rowId = $rowId['value'] ?? null;
                }

                if (!is_scalar($rowId) || (string) $rowId !== (string) $record->row_id) {
                    continue;
                }

                $matches[] = [$gridRecord, $gridData, $index];
            }
        }

        /* Validate matching row */
        if (count($matches) !== 1) {
            throw new RuntimeException(
                'Parent grid row not found or is duplicated.'
            );
        }

        [$gridRecord, $gridData, $index] = $matches[0];

        /* Validate executed date field */
        if (
            !isset($gridData[$index][$key]) ||
            !is_array($gridData[$index][$key]) ||
            !array_key_exists('value', $gridData[$index][$key])
        ) {
            throw new RuntimeException(
                'Executed date field not found in parent grid.'
            );
        }

        $oldField = $gridData[$index][$key];

        /* Skip unchanged value */
        if ($oldField['value'] === $executedDate) {
            return;
        }

        /* Update executed date */
        $gridData[$index][$key]['value'] = $executedDate;

        $gridRecord->update([
            'grid_data' => $gridData,
        ]);

        /* Store executed date audit */
        UserAuditHelper::log(
            'Grid Record',
            'Updated',
            'Parent planner executed date updated successfully.',
            $gridRecord->id,
            [
                'process_record_id' => $record->parent_id,
                'grid_data' => [
                    [
                        'row' => $record->row_id,
                        'fields' => [$oldField],
                    ],
                ],
            ],
            [
                'process_record_id' => $record->parent_id,
                'grid_data' => [
                    [
                        'row' => $record->row_id,
                        'fields' => [$gridData[$index][$key]],
                    ],
                ],
            ],
            GridRecord::class
        );
    }
}