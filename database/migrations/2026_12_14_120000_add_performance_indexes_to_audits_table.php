<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Performance index for record-level audit trails.
 *
 * Every audit-trail / audit-report endpoint (process records, grid records,
 * checklist records, instrument / field / spare / equipment masters) filters
 * audits by `model` + `record_id` (equality or IN) and orders/filters by
 * `created_at`. Without this index each call scans the whole audits table,
 * which is the fastest-growing table in the system (every create, update,
 * attachment and approval writes audit rows).
 *
 * Additive only: no data is modified. Rollback simply drops the index.
 */
return new class extends Migration
{
    private const INDEX = 'audits_model_record_id_created_at_index';

    public function up(): void
    {
        if ($this->indexExists()) {
            return;
        }

        Schema::table('audits', function (Blueprint $table) {
            $table->index(['model', 'record_id', 'created_at'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (!$this->indexExists()) {
            return;
        }

        Schema::table('audits', function (Blueprint $table) {
            $table->dropIndex(self::INDEX);
        });
    }

    private function indexExists(): bool
    {
        return collect(Schema::getIndexes('audits'))->contains(fn ($index) => $index['name'] === self::INDEX);
    }
};
