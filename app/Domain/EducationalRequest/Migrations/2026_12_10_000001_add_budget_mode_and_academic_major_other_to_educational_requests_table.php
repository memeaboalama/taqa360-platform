<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('educational_requests')
            && ! Schema::hasColumn('educational_requests', 'academic_major_other')) {
            Schema::table('educational_requests', function (Blueprint $table) {
                $table->string('academic_major_other')->nullable();
            });
        }

        if (Schema::hasTable('educational_requests')
            && ! Schema::hasColumn('educational_requests', 'budget_mode')) {
            Schema::table('educational_requests', function (Blueprint $table) {
                $table->string('budget_mode')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('educational_requests')
            && (Schema::hasColumn('educational_requests', 'academic_major_other')
                || Schema::hasColumn('educational_requests', 'budget_mode'))) {
            Schema::table('educational_requests', function (Blueprint $table) {
                $columns = [];
                if (Schema::hasColumn('educational_requests', 'academic_major_other')) {
                    $columns[] = 'academic_major_other';
                }
                if (Schema::hasColumn('educational_requests', 'budget_mode')) {
                    $columns[] = 'budget_mode';
                }
                $table->dropColumn($columns);
            });
        }
    }
};
