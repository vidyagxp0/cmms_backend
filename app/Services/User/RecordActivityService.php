<?php

namespace App\Services\User;

use App\Helpers\ResponseHelper;
use App\Models\RecordActivityHistory;

class RecordActivityService
{
    /* get process record activity history */
    public static function getActivityHistory($recordId, $processId = null)
    {
        try {
            $processRecordProcesses = [
                '1',
                '2',
                '3',
                '4',
                '5',
                '6',
                '7',
                '8',
                '9',
                '10',
                '11',
                '12',
            ];

            if ($processId === '13') {
                $column = 'instrument_id';
            } elseif ($processId === '14') {
                $column = 'field_instrument_id';
            } elseif ($processId === '15') {
                $column = 'spare_instrument_id';
            } elseif ($processId === '16') {
                $column = 'equipment_id';
            } elseif (in_array($processId, $processRecordProcesses, true)) {
                $column = 'process_record_id';
            }

            $histories = RecordActivityHistory::with([
                    'activity',
                    'performedBy',
                    'stage',
                    'targetStage',
                ])
                ->where($column, $recordId)
                ->orderBy('performed_at', 'asc')
                ->get();

            $histories->transform(function ($history) {
                return [
                    'id' => $history->id,
                    'activity_name' => $history->activity?->name,
                    'performed_by' => $history->performedBy?->name,
                    'comment' => $history->comment,
                    'performed_at' => $history->performed_at ? $history->performed_at->format('d-m-Y H:i:s') : null,
                ];
            });

            return ResponseHelper::success(
                $histories,
                'Activity history fetched successfully.'
            );
        } catch (\Exception $e) {
            return ResponseHelper::error(
                'Failed to retrieve activity history.',
                500
            );
        }
    }
}