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

    private function createActivities(string $processName, array $steps): void
    {
        $process = Process::where('name', $processName)->first();

        if (!$process) {
            return;
        }

        /* Ordered stages to support repeated stage names */
        $stages = Stage::where('process_id', $process->id)
            ->orderBy('id')
            ->get();

        /* Resolve stage name and occurrence */
        $findStage = function (string $stageRef) use ($stages) {
            [$stageName, $occurrence] = array_pad(
                explode('#', $stageRef, 2),
                2,
                1
            );

            $matches = $stages
                ->filter(fn($stage) =>
                    strcasecmp(
                        trim($stage->name),
                        trim($stageName)
                    ) === 0
                )
                ->values();

            return $matches[((int) $occurrence) - 1] ?? null;
        };

        /* Default backward destination */
        $openedStage = $findStage('Opened');

        /* Processes with special backward activity rules */
        $checklistBackwardProcesses = [
            'Preventive Maintenance',
            'Addendum Preventive Maintenance',
            'Unplanned Preventive Maintenance',
        ];

        /* Stages that must redirect to Checklist Completion */
        $checklistBackwardStages = [
            'Engineering HOD/Designee Review',
            'User Department Review#2',
            'Approved By QA',
        ];

        $isChecklistBackwardProcess = in_array(
            $processName,
            $checklistBackwardProcesses,
            true
        );

        $checklistStage = $isChecklistBackwardProcess
            ? $findStage('Checklist Completion')
            : null;

        foreach ($steps as $index => [$activityName, $from, $to]) {

            $fromStage = $findStage($from);
            $toStage = $findStage($to);

            if (!$fromStage || !$toStage) {
                continue;
            }

            /* Create forward activity */
            $this->makeActivity(
                $activityName,
                $fromStage->id,
                $toStage->id
            );

            /* Submit followed by Cancel */
            if ($index === 0) {
                $cancelledStage = $findStage('Closed - Cancelled');

                if ($cancelledStage) {
                    $this->makeActivity(
                        'Cancel',
                        $fromStage->id,
                        $cancelledStage->id
                    );
                }

                continue;
            }

            /* Default More Info Required destination */
            $backwardStage = $openedStage;

            /* Special backward activity rule */
            if (
                $isChecklistBackwardProcess &&
                in_array($from, $checklistBackwardStages, true)
            ) {
                $backwardStage = $checklistStage;
            }

            /* Create or update backward activity */
            if ($backwardStage) {
                $this->makeMoreInfoActivity(
                    $fromStage->id,
                    $backwardStage->id
                );
            }
        }
    }

    /* Create or update More Info Required activity */
    private function makeMoreInfoActivity(
        int $fromStageId,
        int $targetStageId
    ): void {
        Activity::updateOrCreate(
            [
                'name' => 'More Info Required',
                'from_stage' => $fromStageId,
            ],
            [
                'to_stage' => $targetStageId,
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