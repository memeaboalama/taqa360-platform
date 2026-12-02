<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->string('completion_review_status', 20)->default('not_requested');
            $table->timestamp('completion_requested_at')->nullable();
            $table->timestamp('completion_reviewed_at')->nullable();
            $table->unsignedBigInteger('completion_reviewed_by')->nullable();
            $table->text('completion_rejection_reason')->nullable();
            $table->foreign('completion_reviewed_by')
                ->references('id')->on('admins')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['completion_reviewed_by']);
            $table->dropColumn([
                'completion_review_status',
                'completion_requested_at',
                'completion_reviewed_at',
                'completion_reviewed_by',
                'completion_rejection_reason',
            ]);
        });
    }
};
