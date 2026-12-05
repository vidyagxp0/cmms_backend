<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('process_records', 'planned_month')) {
            Schema::table('process_records', function (Blueprint $table) {
                $table->string('planned_month', 3)
                    ->nullable()
                    ->after('row_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('process_records', function (Blueprint $table) {
            $table->dropColumn('planned_month');
        });
    }
};