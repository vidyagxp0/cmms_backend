<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Process;
use App\Models\Stage;
use Illuminate\Database\Seeder;

class ActivitySeeder extends Seeder
{
    public function run(): void
    {
        $flows = [

            /* Calibration Planner */
            'Calibration Planner' => [
                ['Submit', 'Opened', 'Engineering HOD/Designee Review'],
                ['HOD Review Complete', 'Engineering HOD/Designee Review', 'User Department Review'],
                ['User Department Review Complete', 'User Department Review', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],

            /* Calibration Management */
            'Calibration Management' => [
                ['Submit', 'Opened', 'Engineering HOD/Designee Review'],
                ['HOD Review Complete', 'Engineering HOD/Designee Review', 'QA Approval'],
                ['QA Verification Complete', 'QA Approval', 'Closed - Done'],
            ],

            /* Addendum Calibration */
            'Addendum Calibration' => [
                ['Submit', 'Opened', 'Engineering HOD/Designee Review'],
                ['HOD Review Complete', 'Engineering HOD/Designee Review', 'User Department Review'],
                ['User Department Review Complete', 'User Department Review', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],

            /* Addendum Calibration Management */
            'Addendum Calibration Management' => [
                ['Submit', 'Opened', 'Engineering HOD/Designee Review'],
                ['HOD Review Complete', 'Engineering HOD/Designee Review', 'QA Approval'],
                ['QA Verification Complete', 'QA Approval', 'Closed - Done'],
            ],

            /* Unplanned Calibration Planner */
            'Unplanned Calibration Planner' => [
                ['Submit', 'Opened', 'Closed - Done'],
            ],

            /* Unplanned Calibration Management */
            'Unplanned Calibration Management' => [
                ['Submit', 'Opened', 'Engineering HOD/Designee Review'],
                ['HOD Review Complete', 'Engineering HOD/Designee Review', 'QA Approval'],
                ['QA Verification Complete', 'QA Approval', 'Closed - Done'],
            ],

            /* Preventive Planner */
            'Preventive Planner' => [
                ['Submit', 'Opened', 'Engineering HOD/Designee Review'],
                ['Reviewed By HOD/Designee', 'Engineering HOD/Designee Review', 'User Department Review'],
                ['User Department Review Complete', 'User Department Review', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],

            'Preventive Maintenance' => [
                ['Submit', 'Opened', 'User Department Review'],
                ['User Department Review Complete', 'User Department Review', 'Checklist Completion'],
                ['Submit Checklist', 'Checklist Completion', 'Engineering HOD/Designee Review'],
                ['Engineering Department Review Complete', 'Engineering HOD/Designee Review', 'User Department Review#2'],
                ['User Department Review Complete', 'User Department Review#2', 'Approved By QA'],
                ['QA Approval Complete', 'Approved By QA', 'Closed - Done'],
            ],

            /* Addendum Preventive */
            'Addendum Preventive' => [
                ['Submit', 'Opened', 'Engineering HOD/Designee Review'],
                ['Reviewed By HOD/Designee', 'Engineering HOD/Designee Review', 'User Department Review'],
                ['User Department Review Complete', 'User Department Review', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],

            /* Addendum Preventive Maintenance (same two 'User Department Review' stages as Preventive Maintenance) */
            'Addendum Preventive Maintenance' => [
                ['Submit', 'Opened', 'User Department Review'],
                ['User Department Review Complete', 'User Department Review', 'Checklist Completion'],
                ['Submit Checklist', 'Checklist Completion', 'Engineering HOD/Designee Review'],
                ['Engineering Department Review Complete', 'Engineering HOD/Designee Review', 'User Department Review#2'],
                ['User Department Review Complete', 'User Department Review#2', 'Approved By QA'],
                ['QA Approval Complete', 'Approved By QA', 'Closed - Done'],
            ],

            /* Unplanned Preventive Planner */
            'Unplanned Preventive Planner' => [
                ['Submit', 'Opened', 'Closed - Done'],
            ],

            /* Unplanned Preventive Maintenance */
            'Unplanned Preventive Maintenance' => [
                ['Submit', 'Opened', 'Checklist Completion'],
                ['Submit Checklist', 'Checklist Completion', 'Engineering HOD/Designee Review'],
                ['Engineering Department Review Complete', 'Engineering HOD/Designee Review', 'Approved By QA'],
                ['QA Approval Complete', 'Approved By QA', 'Closed - Done'],
            ],

            /* Masters */
            'Instrument Master' => [
                ['Submit', 'Opened', 'HOD/Designee Review'],
                ['HOD Review Complete', 'HOD/Designee Review', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],

            'Field Instrument Master' => [
                ['Submit', 'Opened', 'HOD/Designee Review'],
                ['HOD Review Complete', 'HOD/Designee Review', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],

            'Spare Instrument Master' => [
                ['Submit', 'Opened', 'HOD/Designee Review'],
                ['HOD Review Complete', 'HOD/Designee Review', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],

            'Equipment Master' => [
                ['Submit', 'Opened', 'HOD/Designee Review'],
                ['HOD Review Complete', 'HOD/Designee Review', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],
        ];

        foreach ($flows as $processName => $steps) {
            $this->createActivities($processName, $steps);
        }
    }

    /* Create Activities in order: Submit, Cancel, Forward, More Info (always back to Opened), Forward, More Info ... */
    private function createActivities(string $processName, array $steps): void
    {
        $process = Process::where('name', $processName)->first();

        if (!$process) {
            return;
        }

        /* Ordered by id so the 1st / 2nd occurrence of a repeated stage name is stable */
        $stages = Stage::where('process_id', $process->id)->orderBy('id')->get();

        /* 'Stage Name' = 1st occurrence, 'Stage Name#2' = 2nd occurrence, ... */
        $findStage = function (string $stageRef) use ($stages) {
            [$stageName, $occurrence] = array_pad(explode('#', $stageRef, 2), 2, 1);

            $matches = $stages
                ->filter(fn($stage) => strcasecmp(trim($stage->name), trim($stageName)) === 0)
                ->values();

            return $matches[((int) $occurrence) - 1] ?? null;
        };

        /* Opened stage of this process - target of every More Info Required */
        $openedStage = $findStage('Opened');

        foreach ($steps as $index => [$activityName, $from, $to]) {
            $fromStage = $findStage($from);
            $toStage = $findStage($to);

            if (!$fromStage || !$toStage) {
                continue;
            }

            /* Forward activity */
            $this->makeActivity($activityName, $fromStage->id, $toStage->id);

            if ($index === 0) {
                /* Submit is followed by Cancel */
                $cancelledStage = $findStage('Closed - Cancelled');

                if ($cancelledStage) {
                    $this->makeActivity('Cancel', $fromStage->id, $cancelledStage->id);
                }

                continue;
            }

            /* Every other stage: More Info Required always goes back to Opened */
            if ($openedStage) {
                $this->makeMoreInfoActivity($fromStage->id, $openedStage->id);
            }
        }
    }

    /* One More Info Required per stage, always pointing to Opened (updates old "previous stage" rows in place) */
    private function makeMoreInfoActivity(int $fromStageId, int $openedStageId): void
    {
        Activity::updateOrCreate(
            [
                'name' => 'More Info Required',
                'from_stage' => $fromStageId,
            ],
            [
                'to_stage' => $openedStageId,
                'is_active' => true,
                'assigned_role' => null,
            ]
        );
    }

    private function makeActivity(string $name, int $fromStageId, int $toStageId): void
    {
        Activity::updateOrCreate(
            [
                'name' => $name,
                'from_stage' => $fromStageId,
                'to_stage' => $toStageId,
            ],
            [
                'is_active' => true,
                'assigned_role' => null,
            ]
        );
    }
}