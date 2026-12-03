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
                ['Submit', 'Opened', 'Reviewed By (HOD/Designee)'],
                ['HOD Review Complete', 'Reviewed By (HOD/Designee)', 'User Department Review (User HOD/Designee)'],
                ['User Department Review Complete', 'User Department Review (User HOD/Designee)', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],

            /* Calibration Management */
            'Calibration Management' => [
                ['Submit', 'Opened', 'Reviewed By HOD/Designee'],
                ['HOD Review Complete', 'Reviewed By HOD/Designee', 'Verified By QA'],
                ['QA Verification Complete', 'Verified By QA', 'Closed - Done'],
            ],

            /* Addendum Calibration */
            'Addendum Calibration' => [
                ['Submit', 'Opened', 'Reviewed By HOD/Designee'],
                ['HOD Review Complete', 'Reviewed By HOD/Designee', 'Reviewed By User Department'],
                ['User Department Review Complete', 'Reviewed By User Department', 'Pending QA Approval'],
                ['QA Approval Complete', 'Pending QA Approval', 'Closed - Done'],
            ],

            /* Addendum Calibration Management */
            'Addendum Calibration Management' => [
                ['Submit', 'Opened', 'Reviewed By HOD/Designee'],
                ['HOD Review Complete', 'Reviewed By HOD/Designee', 'Verified By QA'],
                ['QA Verification Complete', 'Verified By QA', 'Closed - Done'],
            ],

            /* Unplanned Calibration Planner (Opened -> Closed only) */
            'Unplanned Calibration Planner' => [
                ['Submit', 'Opened', 'Closed - Done'],
            ],

            /* Unplanned Calibration Management */
            'Unplanned Calibration Management' => [
                ['Submit', 'Opened', 'Reviewed By HOD/Designee'],
                ['HOD Review Complete', 'Reviewed By HOD/Designee', 'Verified By QA'],
                ['QA Verification Complete', 'Verified By QA', 'Closed - Done'],
            ],

            /* Preventive Planner */
            'Preventive Planner' => [
                ['Submit', 'Opened', 'Reviewed By (HOD/Designee)'],
                ['Reviewed By HOD/Designee', 'Reviewed By (HOD/Designee)', 'User Department Review (HOD/Designee)'],
                ['User Department Review Complete', 'User Department Review (HOD/Designee)', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],

            /* Preventive Maintenance */
            'Preventive Maintenance' => [
                ['Submit', 'Opened', 'Reviewed By (User Department)'],
                ['User Department Review Complete', 'Reviewed By (User Department)', 'Checklist Completion'],
                ['Submit Checklist', 'Checklist Completion', 'Reviewed By (Engineering Department)'],
                ['Engineering Department Review Complete', 'Reviewed By (Engineering Department)', 'Approved By QA'],
                ['QA Approval Complete', 'Approved By QA', 'Closed - Done'],
            ],

            /* Addendum Preventive */
            'Addendum Preventive' => [
                ['Submit', 'Opened', 'Reviewed By (HOD/Designee)'],
                ['Reviewed By HOD/Designee', 'Reviewed By (HOD/Designee)', 'User Department Review (HOD/Designee)'],
                ['User Department Review Complete', 'User Department Review (HOD/Designee)', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],

            /* Addendum Preventive Maintenance */
            'Addendum Preventive Maintenance' => [
                ['Submit', 'Opened', 'Reviewed By (User Department)'],
                ['User Department Review Complete', 'Reviewed By (User Department)', 'Checklist Completion'],
                ['Submit Checklist', 'Checklist Completion', 'Reviewed By (Engineering Department)'],
                ['Engineering Department Review Complete', 'Reviewed By (Engineering Department)', 'Approved By QA'],
                ['QA Approval Complete', 'Approved By QA', 'Closed - Done'],
            ],

            /* Unplanned Preventive Planner (Opened -> Closed only) */
            'Unplanned Preventive Planner' => [
                ['Submit', 'Opened', 'Closed - Done'],
            ],

            /* Unplanned Preventive Maintenance */
            'Unplanned Preventive Maintenance' => [
                ['Submit', 'Opened', 'Reviewed By (Engineering Department)'],
                ['Engineering Department Review Complete', 'Reviewed By (Engineering Department)', 'Approved By QA'],
                ['QA Approval Complete', 'Approved By QA', 'Closed - Done'],
            ],

            /* Masters */
            'Instrument Master' => [
                ['Submit', 'Opened', 'HOD Review'],
                ['HOD Review Complete', 'HOD Review', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],

            'Field Instrument Master' => [
                ['Submit', 'Opened', 'HOD Review'],
                ['HOD Review Complete', 'HOD Review', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],

            'Spare Instrument Master' => [
                ['Submit', 'Opened', 'HOD Review'],
                ['HOD Review Complete', 'HOD Review', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],

            'Equipment Master' => [
                ['Submit', 'Opened', 'HOD Review'],
                ['HOD Review Complete', 'HOD Review', 'QA Approval'],
                ['QA Approval Complete', 'QA Approval', 'Closed - Done'],
            ],
        ];

        foreach ($flows as $processName => $steps) {
            $this->createActivities($processName, $steps);
        }
    }

    /* Create Activities in order: Submit, Cancel, Forward, More Info, Forward, More Info ... */
    private function createActivities(string $processName, array $steps): void
    {
        $process = Process::where('name', $processName)->first();

        if (!$process) {
            return;
        }

        $stages = Stage::where('process_id', $process->id)->get();

        $findStage = function (string $stageName) use ($stages) {
            return $stages->first(
                fn ($stage) => strcasecmp(trim($stage->name), trim($stageName)) === 0
            );
        };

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

            /* Every other forward activity is followed by its More Info Required (back to previous stage) */
            $previousStage = $findStage($steps[$index - 1][1]);

            if ($previousStage) {
                $this->makeActivity('More Info Required', $fromStage->id, $previousStage->id);
            }
        }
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