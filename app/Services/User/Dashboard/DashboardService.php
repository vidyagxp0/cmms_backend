<?php

namespace App\Services\User\Dashboard;

use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function getDashboardCounts()
    {
        /* COUNT(*) in the database instead of loading every master row into memory */
        $instrumentMasters = [
            'master_instruments' => DB::table('instrument_masters')->count(),
            'field_instruments' => DB::table('field_instrument_masters')->count(),
            'spare_instruments' => DB::table('spare_instrument_masters')->count(),
            'equipment_master' => DB::table('equipment_masters')->count(),
        ];

        $processNames = [
            'Calibration Planner',
            'Preventive Maintenance Planner',
            'Preventive Maintenance',
            'Calibration Management',
            'Field Instrument Calibration Addendum',
        ];

        $processes = DB::table('processes')
            ->whereIn('name', $processNames)
            ->get();

        $processCounts = [];

        $processStageIds = $this->getProcessStageIds();

        /* one grouped query for all processes: [process_id][stage_id] => count (was one full SELECT * per process) */
        $stageCounts = [];

        if ($processes->isNotEmpty()) {
            DB::table('process_records')
                ->select('process_id', 'stage_id', DB::raw('COUNT(*) as aggregate'))
                ->whereIn('process_id', $processes->pluck('id')->all())
                ->groupBy('process_id', 'stage_id')
                ->get()
                ->each(function ($row) use (&$stageCounts) {
                    $stageCounts[$row->process_id][$row->stage_id ?? ''] = (int) $row->aggregate;
                });
        }

        foreach ($processes as $process) {
            $stageIds = $processStageIds[$process->name] ?? [
                'Opened' => [],
                'Closed - Done' => [],
            ];

            $total = 0;
            $Opened = 0;
            $closed = 0;

            foreach ($stageCounts[$process->id] ?? [] as $stageId => $count) {
                $total += $count;
                $stageId = $stageId === '' ? null : $stageId;

                if (in_array($stageId, $stageIds['Opened'])) {
                    $Opened += $count;
                } elseif (in_array($stageId, $stageIds['Closed - Done'])) {
                    $closed += $count;
                }
            }

            $processCounts[] = [
                'process_id' => $process->id,
                'process_name' => $process->name,
                'total_records' => $total,
                'Opened_records' => $Opened,
                'Closed - Done_records' => $closed,
            ];
        }

        return [
            'instrument_masters' => $instrumentMasters,
            'process_records' => $processCounts,
        ];
    }

    private function getProcessStageIds()
    {
        return [
            'Calibration Planner' => [
                'Opened' => [1],
                'Closed - Done' => [5],
            ],

            'Preventive Maintenance Planner' => [
                'Opened' => [7],
                'Closed - Done' => [11],
            ],

            'Preventive Maintenance' => [
                'Opened' => [13],
                'Closed - Done' => [17],
            ],

            'Calibration Management' => [
                'Opened' => [19],
                'Closed - Done' => [22],
            ],

            'Field Instrument Calibration Addendum' => [
                'Opened' => [40],
                'Closed - Done' => [44],
            ],
        ];
    }
}
