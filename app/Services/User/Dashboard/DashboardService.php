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
            'Calibration Management',
            'Addendum Calibration',
            'Addendum Calibration Management',
            'Unplanned Calibration Planner',
            'Unplanned Calibration Management',

            /* preventive process planner */
            'Preventive Planner',
            'Preventive Maintenance',
            'Addendum Preventive',
            'Addendum Preventive Maintenance',
            'Unplanned Preventive Planner',
            'Unplanned Preventive Maintenance'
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
            /* calibration stages */
            'Calibration Planner' => [
                'Opened' => [1],
                'Closed - Done' => [5],
            ],
            
            'Calibration Management' => [
                'Opened' => [7],
                'Closed - Done' => [10],
            ],
                        
            'Addendum Calibration' => [
                'Opened' => [12],
                'Closed - Done' => [16],
            ],
                        
            'Addendum Calibration Management' => [
                'Opened' => [18],
                'Closed - Done' => [21],
            ],
                        
            'Unplanned Calibration Planner' => [
                'Opened' => [23],
                'Closed - Done' => [24],
            ],
                        
            'Unplanned Calibration Management' => [
                'Opened' => [26],
                'Closed - Done' => [29],
            ],
                  
            /* preventive stages */
            'Preventive Planner' => [
                'Opened' => [31],
                'Closed - Done' => [35],
            ],
                        
            'Preventive Maintenance' => [
                'Opened' => [37],
                'Closed - Done' => [43],
            ],
                        
            'Addendum Preventivet' => [
                'Opened' => [45],
                'Closed - Done' => [49],
            ],
                        
            'Addendum Preventive Maintenance' => [
                'Opened' => [51],
                'Closed - Done' => [57],
            ],
                        
            'Unplanned Preventive Planner' => [
                'Opened' => [59],
                'Closed - Done' => [60],
            ],
                        
            'Unplanned Preventive Maintenance' => [
                'Opened' => [62],
                'Closed - Done' => [66],
            ],
        ];
    }
}
