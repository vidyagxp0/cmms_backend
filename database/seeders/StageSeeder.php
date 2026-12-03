<?php

namespace Database\Seeders;

use App\Models\Process;
use App\Models\Stage;
use Illuminate\Database\Seeder;

class StageSeeder extends Seeder
{
    public function run(): void
    {
        $processes = Process::pluck('id', 'name');

        $stageData = [

            /* calibration planner and management stages */
            'Calibration Planner' => [
                'Opened',
                'Reviewed By (HOD/Designee)',
                'User Department Review (User HOD/Designee)',
                'QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            'Calibration Management' => [
                'Opened',
                'Reviewed By HOD/Designee',
                'Verified By QA',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            /* calibration addendum */
            'Addendum Calibration' => [
                'Opened',
                'Reviewed By HOD/Designee',
                'Reviewed By User Department',
                'Pending QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            'Addendum Calibration Management' => [
                'Opened',
                'Reviewed By HOD/Designee',
                'Verified By QA',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            /* Unplanned Calibration */
            'Unplanned Calibration Planner' => [
                'Opened',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            'Unplanned Calibration Management' => [
                'Opened',
                'Reviewed By HOD/Designee',
                'Verified By QA',
                'Closed - Done',
                'Closed - Cancelled',
            ],


            /* preventive planner and maintenace stages */
            'Preventive Planner' => [
                'Opened',
                'Reviewed By (HOD/Designee)',
                'User Department Review (HOD/Designee)',
                'QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            'Preventive Maintenance' => [
                'Opened',
                'Reviewed By (User Department)',
                'Checklist Completion',
                'Reviewed By (Engineering Department)',
                'Approved By QA',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            /* preventive addendum */
            'Addendum Preventive' => [
                'Opened',
                'Reviewed By (HOD/Designee)',
                'User Department Review (HOD/Designee)',
                'QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            'Addendum Preventive Maintenance' => [
                'Opened',
                'Reviewed By (User Department)',
                'Checklist Completion',
                'Reviewed By (Engineering Department)',
                'Approved By QA',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            /* unplanned preventive planner and maintenance */
            'Unplanned Preventive Planner' => [
                'Opened',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            'Unplanned Preventive Maintenance' => [
                'Opened',
                'Reviewed By (Engineering Department)',
                'Approved By QA',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            /* masters stages */
            'Instrument Master' => [
                'Opened',
                'HOD/Designee Review',
                'QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            'Field Instrument Master' => [
                'Opened',
                'HOD/Designee Review',
                'QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            'Spare Instrument Master' => [
                'Opened',
                'HOD/Designee Review',
                'QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            'Equipment Master' => [
                'Opened',
                'HOD/Designee Review',
                'QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],
        ];

        foreach ($stageData as $processName => $stages) {
            $processId = $processes[$processName] ?? null;

            if (!$processId) {
                continue;
            }

            foreach ($stages as $stageName) {
                Stage::firstOrCreate(
                    [
                        'process_id' => $processId,
                        'name' => $stageName,
                    ],
                    [
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}