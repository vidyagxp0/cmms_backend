<?php

namespace Database\Seeders;

use App\Models\Process;
use Illuminate\Database\Seeder;

class ProcessSeeder extends Seeder
{
    public function run(): void
    {
        $processes = [

            /* calibration planner and management */
            ['Calibration Planner', false],
            ['Calibration Management', true],

            /* calibration addendum */
            ['Addendum Calibration', false],
            ['Addendum Calibration Management', true],

            /* unplanned calibration */
            ['Unplanned Calibration Planner', false],
            ['Unplanned Calibration Management', true],

            /* preventive planner and maintenance */
            ['Preventive Planner', false],
            ['Preventive Maintenance', true],

            /* preventive addendum */
            ['Addendum Preventive', false],
            ['Addendum Preventive Maintenance', true],

            /* unplanned preventive */
            ['Unplanned Preventive Planner', false],
            ['Unplanned Preventive Maintenance', true],

            /* masters */
            ['Instrument Master', false],
            ['Field Instrument Master', false],
            ['Spare Instrument Master', false],
            ['Equipment Master', false],
        ];

        $rows = [];

        foreach ($processes as [$name, $isChild]) {
            $rows[] = [
                'name' => $name,
                'is_child' => $isChild,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        Process::insert($rows);
    }
}