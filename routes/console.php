<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


/* Generate annual preventive planner */
Schedule::command('preventive:generate-yearly')
    ->yearlyOn(1, 1, '00:00')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping(60);

/* generate calibration planner */
Schedule::command('calibration:generate-yearly')
    ->yearlyOn(1, 1, '00:00')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping(60);