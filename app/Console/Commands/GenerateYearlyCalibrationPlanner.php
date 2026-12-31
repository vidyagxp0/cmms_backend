<?php

namespace App\Console\Commands;

use App\Services\Automation\YearlyCalibrationPlannerService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class GenerateYearlyCalibrationPlanner extends Command
{
    protected $signature = 'calibration:generate-yearly
                            {--dry-run : Preview without creating records}
                            {--year= : Target year for preview}
                            {--force : Allow recovery after January 1}';

    protected $description = 'Generate the annual calibration planners';

    public function handle(): int
    {
        $today = CarbonImmutable::now('Asia/Kolkata');

        $dryRun = (bool) $this->option('dry-run');

        $year = $this->option('year') ?? $today->year;

        if (
            !ctype_digit((string) $year) ||
            (int) $year < 2000 ||
            (int) $year > 9999
        ) {
            $this->error('Invalid target year.');

            return self::FAILURE;
        }

        if (
            !$dryRun &&
            (
                (int) $year !== $today->year ||
                (
                    $today->format('m-d') !== '01-01' &&
                    !$this->option('force')
                )
            )
        ) {
            $this->error(
                'Generation is allowed on January 1 or with --force for the current year.'
            );

            return self::FAILURE;
        }

        try {
            $result = YearlyCalibrationPlannerService::generate(
                (int) $year,
                $dryRun
            );

            $this->info(
                json_encode(
                    $result,
                    JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
                )
            );

            return self::SUCCESS;

        } catch (\Throwable $e) {
            report($e);

            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}