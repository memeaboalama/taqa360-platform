<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Some installations recorded the migrations without all their history tables.
        // Reuse the guarded definitions to retain the original keys and constraints.
        foreach ([
            '2026_11_16_000003_create_order_settlement_histories_table',
            '2026_11_16_000005_create_driver_collection_failure_reports',
            '2026_11_18_000000_add_driver_settlement_batch_fields',
            '2026_12_15_000001_add_failure_type_to_driver_collection_failure_reports',
        ] as $migration) {
            (require __DIR__.'/'.$migration.'.php')->up();
        }
    }

    public function down(): void
    {
        // Never drop existing reports, settlement history or financial evidence on rollback.
    }
};
