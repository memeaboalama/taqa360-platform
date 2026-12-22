<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('order_settlements')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('order_settlements'));
        if ($indexes->contains(fn (array $index): bool =>
            ($index['unique'] ?? false) && ($index['columns'] ?? []) === ['order_id'])) {
            Schema::table('order_settlements', function (Blueprint $table): void {
                $table->dropUnique('order_settlements_order_id_unique');
            });
        }

        $hasHistoryIndex = $indexes->contains(fn (array $index): bool =>
            ($index['columns'] ?? []) === ['order_id', 'status']);
        if (!$hasHistoryIndex) {
            Schema::table('order_settlements', function (Blueprint $table): void {
                $table->index(['order_id', 'status'], 'order_settlements_order_status_index');
            });
        }
    }

    public function down(): void
    {
        // Settlement history must remain available after a rejected resubmission.
    }
};
