<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('driver_collection_failure_reports')) {
            (require __DIR__.'/2026_11_16_000005_create_driver_collection_failure_reports.php')->up();
        }
        if (Schema::hasColumn('driver_collection_failure_reports', 'failure_type')) {
            return;
        }

        Schema::table('driver_collection_failure_reports', function (Blueprint $table) {
            $table->string('failure_type', 30)->default('collection')->after('driver_id');
            $table->index(['failure_type', 'status'], 'dcfr_type_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('driver_collection_failure_reports', function (Blueprint $table) {
            $table->dropIndex('dcfr_type_status_idx');
            $table->dropColumn('failure_type');
        });
    }
};
