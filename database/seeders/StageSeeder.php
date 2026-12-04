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
                'Engineering HOD/Designee Review',
                'User Department Review',
                'QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            'Calibration Management' => [
                'Opened',
                'Engineering HOD/Designee Review',
                'QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            /* calibration addendum */
            'Addendum Calibration' => [
                'Opened',
                'Engineering HOD/Designee Review',
                'User Department Review',
                'QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            'Addendum Calibration Management' => [
                'Opened',
                'Engineering HOD/Designee Review',
                'QA Approval',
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
                'Engineering HOD/Designee Review',
                'QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],


            /* preventive planner and maintenace stages */
            'Preventive Planner' => [
                'Opened',
                'Engineering HOD/Designee Review',
                'User Department Review',
                'QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            'Preventive Maintenance' => [
                'Opened',
                'User Department Review',
                'Checklist Completion',
                'Engineering HOD/Designee Review',
                'User Department Review',
                'Approved By QA',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            /* preventive addendum */
            'Addendum Preventive' => [
                'Opened',
                'Engineering HOD/Designee Review',
                'User Department Review',
                'QA Approval',
                'Closed - Done',
                'Closed - Cancelled',
            ],

            'Addendum Preventive Maintenance' => [
                'Opened',
                'User Department Review',
                'Checklist Completion',
                'Engineering HOD/Designee Review',
                'User Department Review',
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
                'Checklist Completion',
                'Engineering HOD/Designee Review',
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
            foreach ($stages as $index => $stageName) {
                $occurrence = count(array_keys(array_slice($stages, 0, $index + 1), $stageName, true));

                $existing = Stage::where('process_id', $processId)
                    ->where('name', $stageName)
                    ->count();

                if ($existing < $occurrence) {
                    Stage::create([
                        'process_id' => $processId,
                        'name' => $stageName,
                        'is_active' => true,
                    ]);
                }
            }
        }
    }
}