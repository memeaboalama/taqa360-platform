<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_reads', function (Blueprint $table): void {
            $table->id();
            $table->string('notifiable_type', 100);
            $table->unsignedBigInteger('notifiable_id');
            $table->string('source', 16)->default('feed');
            $table->string('notification_id', 64);
            $table->timestamp('read_at');
            $table->unique(['notifiable_type', 'notifiable_id', 'source', 'notification_id'], 'notification_reads_recipient_source_unique');
            $table->index(['source', 'notification_id'], 'notification_reads_source_notification_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_reads');
    }
};
