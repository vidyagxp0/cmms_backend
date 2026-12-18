<?php

namespace App\Helpers;

use App\Models\GridRecord;
use App\Models\ProcessRecord;

class CalibrationDateHelper
{
    /* Update calibration done date on QA verification */
    public static function updateCalibrationDoneDate(
        int $processRecordId,
        string $calibrationDoneDate,
        bool $preserveHistoricalDates = false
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

                    /* Preserve inherited calibration date */
                    if (
                        $preserveHistoricalDates &&
                        is_array($field) &&
                        !empty($field['source_record_id']) &&
                        !empty($field['value'])
                    ) {
                        continue;
                    }
                    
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

    /* Fetch previous calibration dates */
    public static function getPreviousCalibrationDates(
        int $processRecordId,
        array $instrumentIds
    ): array {
        $currentRecord = ProcessRecord::findOrFail($processRecordId);

        $instrumentIds = array_unique(array_map('strval', $instrumentIds));

        if (empty($instrumentIds)) {
            return [];
        }

        $dates = [];

        $records = ProcessRecord::with('gridRecords')
            ->where('process_id', $currentRecord->process_id)
            ->where('id', '!=', $processRecordId)
            ->whereHas('stage', function ($query) {
                $query->where('name', 'Closed - Done');
            })
            ->orderByDesc('id')
            ->get();

        foreach ($records as $record) {
            foreach ($record->gridRecords as $gridRecord) {
                $gridData = $gridRecord->grid_data ?? [];

                if (is_string($gridData)) {
                    $gridData = json_decode($gridData, true);
                }

                if (!is_array($gridData)) {
                    continue;
                }

                foreach ($gridData as $group) {
                    if (($group['name'] ?? null) !== 'masterInstrumentsDetails') {
                        continue;
                    }

                    foreach ($group['rows'] ?? [] as $row) {
                        $instrumentId = (string) ($row['name']['value'] ?? '');

                        if (
                            $instrumentId === '' ||
                            !in_array($instrumentId, $instrumentIds, true) ||
                            isset($dates[$instrumentId])
                        ) {
                            continue;
                        }

                        $doneDate = $row['calibrationdoneDATE']['value'] ?? null;

                        if (empty($doneDate)) {
                            continue;
                        }

                        $dates[$instrumentId] = [
                            'calibration_done_date' => $doneDate,
                            'source_record_id' => $row['calibrationdoneDATE']['source_record_id']
                                ?? $record->id,
                        ];
                    }
                }
            }

            if (count($dates) === count($instrumentIds)) {
                break;
            }
        }

        return $dates;
    }

    /* Populate historical calibration dates */
    public static function applyPreviousCalibrationDates(
        int $processRecordId,
        array $gridData,
        array $oldGridData = []
    ): array {
        $instrumentIds = [];
        $existingDates = [];

        foreach ($oldGridData as $group) {
            if (($group['name'] ?? null) !== 'masterInstrumentsDetails') {
                continue;
            }

            foreach ($group['rows'] ?? [] as $row) {
                $instrumentId = (string) ($row['name']['value'] ?? '');
                $field = $row['calibrationdoneDATE'] ?? [];

                if (
                    $instrumentId !== '' &&
                    !empty($field['source_record_id']) &&
                    !empty($field['value'])
                ) {
                    $existingDates[$instrumentId] = [
                        'calibration_done_date' => $field['value'],
                        'source_record_id' => $field['source_record_id'],
                    ];
                }
            }
        }

        foreach ($gridData as $group) {
            if (($group['name'] ?? null) !== 'masterInstrumentsDetails') {
                continue;
            }

            foreach ($group['rows'] ?? [] as $row) {
                $instrumentId = $row['name']['value'] ?? null;

                if (!empty($instrumentId)) {
                    $instrumentIds[] = $instrumentId;
                }
            }
        }

        $previousDates = self::getPreviousCalibrationDates(
            $processRecordId,
            $instrumentIds
        );

        foreach ($gridData as $groupIndex => $group) {
            if (($group['name'] ?? null) !== 'masterInstrumentsDetails') {
                continue;
            }

            foreach ($group['rows'] ?? [] as $rowIndex => $row) {
                $instrumentId = (string) ($row['name']['value'] ?? '');

                $field = $row['calibrationdoneDATE'] ?? [
                    'key' => 'calibrationdoneDATE',
                    'label' => 'calibrationdoneDATE',
                    'value' => null,
                ];

                unset($field['source_record_id']);

                $history = $existingDates[$instrumentId]
                    ?? $previousDates[$instrumentId]
                    ?? null;

                if ($history) {
                    $field['value'] = $history['calibration_done_date'];
                    $field['source_record_id'] = $history['source_record_id'];
                } else {
                    $field['value'] = null;
                }

                $gridData[$groupIndex]['rows'][$rowIndex]['calibrationdoneDATE'] = $field;
            }
        }

        return $gridData;
    }
}