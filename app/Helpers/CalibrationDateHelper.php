<?php

namespace App\Helpers;

use App\Models\GridRecord;

class CalibrationDateHelper
{
    /* Update calibration done date on QA verification */
    public static function updateCalibrationDoneDate(
        int $processRecordId,
        string $calibrationDoneDate
    ): void {
        $gridRecords = GridRecord::where('process_record_id', $processRecordId)
            ->lockForUpdate()
            ->get();

        foreach ($gridRecords as $gridRecord) {
            $gridData = $gridRecord->grid_data ?? [];

            if (is_string($gridData)) {
                $gridData = json_decode($gridData, true, 512, JSON_THROW_ON_ERROR);
            }

            if (!is_array($gridData)) {
                continue;
            }

            $oldChanges = [];
            $newChanges = [];

            foreach ($gridData as $groupIndex => $group) {
                if (
                    !is_array($group) ||
                    ($group['name'] ?? null) !== 'masterInstrumentsDetails' ||
                    !is_array($group['rows'] ?? null)
                ) {
                    continue;
                }

                foreach ($group['rows'] as $rowIndex => $row) {
                    if (!is_array($row) || empty($row)) {
                        continue;
                    }

                    $field = $row['calibrationdoneDATE'] ?? null;
                    $oldDate = is_array($field)
                        ? ($field['value'] ?? null)
                        : $field;

                    if ($oldDate === $calibrationDoneDate) {
                        continue;
                    }

                    /* Preserve existing field structure */
                    $field = is_array($field)
                        ? $field
                        : [
                            'key' => 'calibrationdoneDATE',
                            'label' => 'calibrationdoneDATE',
                        ];

                    $field['value'] = $calibrationDoneDate;

                    $gridData[$groupIndex]['rows'][$rowIndex]['calibrationdoneDATE'] = $field;

                    /* Prepare old audit values */
                    $oldChanges[] = [
                        'grid_label' => 'Master Instruments Details',
                        'row' => $rowIndex + 1,
                        'fields' => [
                            [
                                'key' => 'calibrationdoneDATE',
                                'label' => 'Calibration Done Date',
                                'value' => $oldDate,
                            ],
                        ],
                    ];

                    /* Prepare new audit values */
                    $newChanges[] = [
                        'grid_label' => 'Master Instruments Details',
                        'row' => $rowIndex + 1,
                        'fields' => [
                            [
                                'key' => 'calibrationdoneDATE',
                                'label' => 'Calibration Done Date',
                                'value' => $calibrationDoneDate,
                            ],
                        ],
                    ];
                }
            }

            if (empty($newChanges)) {
                continue;
            }

            /* Update grid data */
            $gridRecord->update([
                'grid_data' => $gridData,
            ]);

            /* Record grid audit */
            UserAuditHelper::log(
                'Grid Record',
                'Updated',
                'Calibration done date updated on QA verification.',
                $gridRecord->id,
                [
                    'process_record_id' => $processRecordId,
                    'grid_data' => $oldChanges,
                ],
                [
                    'process_record_id' => $processRecordId,
                    'grid_data' => $newChanges,
                ],
                GridRecord::class
            );
        }
    }
}