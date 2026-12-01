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
        /* Calibration Planner */
        $this->createActivities(
            'Calibration Planner',
            [
                [
                    'from' => 'Opened',
                    'to' => 'Reviewed By (HOD/Designee)',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'Reviewed By (HOD/Designee)',
                    'to' => 'User Department Review (User HOD/Designee)',
                    'name' => 'HOD Review Complete',
                ],
                [
                    'from' => 'User Department Review (User HOD/Designee)',
                    'to' => 'QA Approval',
                    'name' => 'User Department Review Complete',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'Closed - Done',
                    'name' => 'QA Approval Complete',
                ],
            ],
            [
                [
                    'from' => 'Reviewed By (HOD/Designee)',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'User Department Review (User HOD/Designee)',
                    'to' => 'Reviewed By (HOD/Designee)',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'User Department Review (User HOD/Designee)',
                    'name' => 'More Info Required',
                ],
            ]
        );

        /* Preventive Maintenance Planner */
        $this->createActivities(
            'Preventive Maintenance Planner',
            [
                [
                    'from' => 'Opened',
                    'to' => 'Reviewed By (HOD/Designee)',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'Reviewed By (HOD/Designee)',
                    'to' => 'User Department Review (HOD/Designee)',
                    'name' => 'Reviewed By HOD/Designee',
                ],
                [
                    'from' => 'User Department Review (HOD/Designee)',
                    'to' => 'QA Approval',
                    'name' => 'User Department Review Complete',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'Closed - Done',
                    'name' => 'QA Approval Complete',
                ],
            ],
            [
                [
                    'from' => 'Reviewed By (HOD/Designee)',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'User Department Review (HOD/Designee)',
                    'to' => 'Reviewed By (HOD/Designee)',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'User Department Review (HOD/Designee)',
                    'name' => 'More Info Required',
                ],
            ]
        );

        /* Preventive Maintenance */
        $this->createActivities(
            'Preventive Maintenance',
            [
                [
                    'from' => 'Opened',
                    'to' => 'Reviewed By (User Department)',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'Reviewed By (User Department)',
                    'to' => 'Checklist Completion',
                    'name' => 'User Department Review Complete',
                ],
                [
                    'from' => 'Checklist Completion',
                    'to' => 'Reviewed By (Engineering Department)',
                    'name' => 'Submit Checklist',
                ],
                [
                    'from' => 'Reviewed By (Engineering Department)',
                    'to' => 'Approved By QA',
                    'name' => 'Engineering Department Review Complete',
                ],
                [
                    'from' => 'Approved By QA',
                    'to' => 'Closed - Done',
                    'name' => 'QA Approval Complete',
                ],
            ],
            [
                [
                    'from' => 'Reviewed By (User Department)',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Checklist Completion',
                    'to' => 'Reviewed By (User Department)',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Reviewed By (Engineering Department)',
                    'to' => 'Checklist Completion',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Approved By QA',
                    'to' => 'Reviewed By (Engineering Department)',
                    'name' => 'More Info Required',
                ],
            ]
        );

        /* Calibration Management */
        $this->createActivities(
            'Calibration Management',
            [
                [
                    'from' => 'Opened',
                    'to' => 'Reviewed By HOD/Designee',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'Reviewed By HOD/Designee',
                    'to' => 'Verified By QA',
                    'name' => 'HOD Review Complete',
                ],
                [
                    'from' => 'Verified By QA',
                    'to' => 'Closed - Done',
                    'name' => 'QA Verification Complete',
                ],
            ],
            [
                [
                    'from' => 'Reviewed By HOD/Designee',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Verified By QA',
                    'to' => 'Reviewed By HOD/Designee',
                    'name' => 'More Info Required',
                ],
            ]
        );

        /* Instrument Master */
        $this->createActivities(
            'Instrument Master',
            [
                [
                    'from' => 'Opened',
                    'to' => 'HOD Review',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'HOD Review',
                    'to' => 'QA Approval',
                    'name' => 'HOD Review Complete',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'Closed - Done',
                    'name' => 'QA Approval Complete',
                ],
            ],
            [
                [
                    'from' => 'HOD Review',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'HOD Review',
                    'name' => 'More Info Required',
                ],
            ]
        );

        
        /* Field Instrument Master */
        $this->createActivities(
            'Field Instrument Master',
            [
                [
                    'from' => 'Opened',
                    'to' => 'HOD Review',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'HOD Review',
                    'to' => 'QA Approval',
                    'name' => 'HOD Review Complete',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'Closed - Done',
                    'name' => 'QA Approval Complete',
                ],
            ],
            [
                [
                    'from' => 'HOD Review',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'HOD Review',
                    'name' => 'More Info Required',
                ],
            ]
        );

        /* Field Instrument Calibration Planner */
        $this->createActivities(
            'Field Instrument Planner',
            [
                [
                    'from' => 'Opened',
                    'to' => 'Reviewed By HOD/Designee (Engineering)',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'Reviewed By HOD/Designee (Engineering)',
                    'to' => 'Reviewed By User Department',
                    'name' => 'HOD Review Complete',
                ],
                [
                    'from' => 'Reviewed By User Department',
                    'to' => 'Pending QA Approval',
                    'name' => 'User Department Review Complete',
                ],
                [
                    'from' => 'Pending QA Approval',
                    'to' => 'Closed - Done',
                    'name' => 'QA Approval Complete',
                ],
            ],
            [
                [
                    'from' => 'Reviewed By HOD/Designee (Engineering)',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Reviewed By User Department',
                    'to' => 'Reviewed By HOD/Designee (Engineering)',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Pending QA Approval',
                    'to' => 'Reviewed By User Department',
                    'name' => 'More Info Required',
                ],
            ]
        );

        
        /* Field Instrument Calibration Addendum */
        $this->createActivities(
            'Field Instrument Calibration Addendum',
            [
                [
                    'from' => 'Opened',
                    'to' => 'Reviewed By HOD/Designee (Engineering)',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'Reviewed By HOD/Designee (Engineering)',
                    'to' => 'Reviewed By User Department',
                    'name' => 'HOD Review Complete',
                ],
                [
                    'from' => 'Reviewed By User Department',
                    'to' => 'Pending QA Approval',
                    'name' => 'User Department Review Complete',
                ],
                [
                    'from' => 'Pending QA Approval',
                    'to' => 'Closed - Done',
                    'name' => 'QA Approval Complete',
                ],
            ],
            [
                [
                    'from' => 'Reviewed By HOD/Designee (Engineering)',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Reviewed By User Department',
                    'to' => 'Reviewed By HOD/Designee (Engineering)',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Pending QA Approval',
                    'to' => 'Reviewed By User Department',
                    'name' => 'More Info Required',
                ],
            ]
        );

        /* Spare Instrument Master */
        $this->createActivities(
            'Spare Instrument Master',
            [
                [
                    'from' => 'Opened',
                    'to' => 'HOD Review',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'HOD Review',
                    'to' => 'QA Approval',
                    'name' => 'HOD Review Complete',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'Closed - Done',
                    'name' => 'QA Approval Complete',
                ],
            ],
            [
                [
                    'from' => 'HOD Review',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'HOD Review',
                    'name' => 'More Info Required',
                ],
            ]
        );

        /* Equipment Master */
        $this->createActivities(
            'Equipment Master',
            [
                [
                    'from' => 'Opened',
                    'to' => 'HOD Review',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'HOD Review',
                    'to' => 'QA Approval',
                    'name' => 'HOD Review Complete',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'Closed - Done',
                    'name' => 'QA Approval Complete',
                ],
            ],
            [
                [
                    'from' => 'HOD Review',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'HOD Review',
                    'name' => 'More Info Required',
                ],
            ]
        );


        /* Preventive Addendum */
        $this->createActivities(
            'Preventive Addendum',
            [
                [
                    'from' => 'Opened',
                    'to' => 'Reviewed By HOD/Designee (Engineering)',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'Reviewed By HOD/Designee (Engineering)',
                    'to' => 'Pending QA Approval',
                    'name' => 'HOD Review Complete',
                ],
                [
                    'from' => 'Pending QA Approval',
                    'to' => 'Closed - Done',
                    'name' => 'QA Approval Complete',
                ],
            ],
            [
                [
                    'from' => 'Reviewed By HOD/Designee (Engineering)',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Pending QA Approval',
                    'to' => 'Reviewed By HOD/Designee (Engineering)',
                    'name' => 'More Info Required',
                ],
            ]
        );

        /* Addendum Calibration Management */
        $this->createActivities(
            'Addendum Calibration Management',
            [
                [
                    'from' => 'Opened',
                    'to' => 'Reviewed By HOD/Designee',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'Reviewed By HOD/Designee',
                    'to' => 'Verified By QA',
                    'name' => 'HOD Review Complete',
                ],
                [
                    'from' => 'Verified By QA',
                    'to' => 'Closed - Done',
                    'name' => 'QA Verification Complete',
                ],
            ],
            [
                [
                    'from' => 'Reviewed By HOD/Designee',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Verified By QA',
                    'to' => 'Reviewed By HOD/Designee',
                    'name' => 'More Info Required',
                ],
            ]
        );

        /* Addendum Preventive Management */
        $this->createActivities(
            'Addendum Preventive Management',
            [
                [
                    'from' => 'Opened',
                    'to' => 'Reviewed By HOD/Designee',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'Reviewed By HOD/Designee',
                    'to' => 'Verified By QA',
                    'name' => 'HOD Review Complete',
                ],
                [
                    'from' => 'Verified By QA',
                    'to' => 'Closed - Done',
                    'name' => 'QA Verification Complete',
                ],
            ],
            [
                [
                    'from' => 'Reviewed By HOD/Designee',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Verified By QA',
                    'to' => 'Reviewed By HOD/Designee',
                    'name' => 'More Info Required',
                ],
            ]
        );

        /* Unplanned Calibration Planner */
        $this->createActivities(
            'Unplanned Calibration Planner',
            [
                [
                    'from' => 'Opened',
                    'to' => 'Reviewed By HOD/Designee (Engineering)',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'Reviewed By HOD/Designee (Engineering)',
                    'to' => 'Reviewed By User Department',
                    'name' => 'HOD Review Complete',
                ],
                [
                    'from' => 'Reviewed By User Department',
                    'to' => 'Pending QA Approval',
                    'name' => 'User Department Review Complete',
                ],
                [
                    'from' => 'Pending QA Approval',
                    'to' => 'Closed - Done',
                    'name' => 'QA Approval Complete',
                ],
            ],
            [
                [
                    'from' => 'Reviewed By HOD/Designee (Engineering)',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Reviewed By User Department',
                    'to' => 'Reviewed By HOD/Designee (Engineering)',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Pending QA Approval',
                    'to' => 'Reviewed By User Department',
                    'name' => 'More Info Required',
                ],
            ]
        );

        /* Unplanned Calibration Management */
        $this->createActivities(
            'Unplanned Calibration Management',
            [
                [
                    'from' => 'Opened',
                    'to' => 'Reviewed By HOD/Designee',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'Reviewed By HOD/Designee',
                    'to' => 'Verified By QA',
                    'name' => 'HOD Review Complete',
                ],
                [
                    'from' => 'Verified By QA',
                    'to' => 'Closed - Done',
                    'name' => 'QA Verification Complete',
                ],
            ],
            [
                [
                    'from' => 'Reviewed By HOD/Designee',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Verified By QA',
                    'to' => 'Reviewed By HOD/Designee',
                    'name' => 'More Info Required',
                ],
            ]
        );

        /* Unplanned Preventive Planner */
        $this->createActivities(
            'Unplanned Preventive Planner',
            [
                [
                    'from' => 'Opened',
                    'to' => 'Reviewed By (HOD/Designee)',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'Reviewed By (HOD/Designee)',
                    'to' => 'User Department Review (HOD/Designee)',
                    'name' => 'Reviewed By HOD/Designee',
                ],
                [
                    'from' => 'User Department Review (HOD/Designee)',
                    'to' => 'QA Approval',
                    'name' => 'User Department Review Complete',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'Closed - Done',
                    'name' => 'QA Approval Complete',
                ],
            ],
            [
                [
                    'from' => 'Reviewed By (HOD/Designee)',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'User Department Review (HOD/Designee)',
                    'to' => 'Reviewed By (HOD/Designee)',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'QA Approval',
                    'to' => 'User Department Review (HOD/Designee)',
                    'name' => 'More Info Required',
                ],
            ]
        );

        
        /* Unplanned Preventive Maintenance */
        $this->createActivities(
            'Unplanned Preventive Maintenance',
            [
                [
                    'from' => 'Opened',
                    'to' => 'Reviewed By (User Department)',
                    'name' => 'Submit',
                ],
                [
                    'from' => 'Reviewed By (User Department)',
                    'to' => 'Checklist Completion',
                    'name' => 'User Department Review Complete',
                ],
                [
                    'from' => 'Checklist Completion',
                    'to' => 'Reviewed By (Engineering Department)',
                    'name' => 'Submit Checklist',
                ],
                [
                    'from' => 'Reviewed By (Engineering Department)',
                    'to' => 'Approved By QA',
                    'name' => 'Engineering Department Review Complete',
                ],
                [
                    'from' => 'Approved By QA',
                    'to' => 'Closed - Done',
                    'name' => 'QA Approval Complete',
                ],
            ],
            [
                [
                    'from' => 'Reviewed By (User Department)',
                    'to' => 'Opened',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Checklist Completion',
                    'to' => 'Reviewed By (User Department)',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Reviewed By (Engineering Department)',
                    'to' => 'Checklist Completion',
                    'name' => 'More Info Required',
                ],
                [
                    'from' => 'Approved By QA',
                    'to' => 'Reviewed By (Engineering Department)',
                    'name' => 'More Info Required',
                ],
            ]
        );
    }

    
    /* Create Activities */
    private function createActivities(
        string $processName,
        array $forwardActivities,
        array $backwardActivities
    ): void {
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

        /* Create cancellation activity independently for every process */
        $openedStage = $findStage('Opened');

        $cancelledStage = $findStage('Closed - Cancelled')
            ?? $findStage('Close - Cancelled');

        if ($openedStage && $cancelledStage) {
            Activity::updateOrCreate(
                [
                    'name' => 'Cancel',
                    'from_stage' => $openedStage->id,
                    'to_stage' => $cancelledStage->id,
                ],
                [
                    'is_active' => true,
                    'assigned_role' => null,
                ]
            );
        }

        /* Create forward activities */
        foreach ($forwardActivities as $forwardActivity) {
            $fromStage = $findStage($forwardActivity['from']);
            $toStage = $findStage($forwardActivity['to']);

            if (!$fromStage || !$toStage) {
                continue;
            }

            Activity::updateOrCreate(
                [
                    'name' => $forwardActivity['name'],
                    'from_stage' => $fromStage->id,
                    'to_stage' => $toStage->id,
                ],
                [
                    'is_active' => true,
                    'assigned_role' => null,
                ]
            );
        }

        /* Create backward activities */
        foreach ($backwardActivities as $backwardActivity) {
            $fromStage = $findStage($backwardActivity['from']);
            $toStage = $findStage($backwardActivity['to']);

            if (!$fromStage || !$toStage) {
                continue;
            }

            Activity::updateOrCreate(
                [
                    'name' => $backwardActivity['name'],
                    'from_stage' => $fromStage->id,
                    'to_stage' => $toStage->id,
                ],
                [
                    'is_active' => true,
                    'assigned_role' => null,
                ]
            );
        }
    }

}
