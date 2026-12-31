<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('yearly_calibration_planner_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->string('instrument_type', 32);
            $table->unsignedBigInteger('source_record_id');
            $table->unsignedBigInteger('process_record_id')->unique();
            $table->timestamp('created_at');

            $table->unique(
                ['year', 'instrument_type'],
                'yearly_calibration_year_type_unique'
            );
        });

        Schema::create('yearly_calibration_rollover_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('source_record_id');
            $table->unsignedInteger('source_row_id');
            $table->unsignedBigInteger('target_record_id');
            $table->unsignedInteger('target_row_id');
            $table->string('instrument_code', 255);
            $table->string('category', 2);
            $table->date('planned_date');
            $table->date('next_planned_date');

            $table->unique(
                ['source_record_id', 'source_row_id'],
                'calibration_rollover_source_unique'
            );

            $table->index(
                ['target_record_id', 'target_row_id'],
                'calibration_rollover_target_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('yearly_calibration_rollover_rows');
        Schema::dropIfExists('yearly_calibration_planner_runs');
    }
};