<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_agreements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assignment_id')->unique()->constrained('assignments')->cascadeOnDelete();
            $table->foreignId('educator_id')->constrained('educators')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedSmallInteger('commission_bps');
            $table->text('scope');
            $table->string('status', 32)->default('pending_acceptance');
            $table->string('acceptance_reference', 120)->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->index(['educator_id', 'status']);
        });

        Schema::create('finance_stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agreement_id')->constrained('finance_agreements')->cascadeOnDelete();
            $table->string('title', 120);
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedSmallInteger('position');
            $table->date('due_date')->nullable();
            $table->string('work_status', 32)->default('pending');
            $table->text('delivery_note')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['agreement_id', 'position']);
        });

        Schema::create('finance_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stage_id')->constrained('finance_stages')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->string('reference', 120)->unique();
            $table->string('method', 32);
            $table->string('status', 32)->default('pending');
            $table->foreignId('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index(['stage_id', 'status']);
        });

        Schema::create('finance_settlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('educator_id')->constrained('educators')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->string('status', 32)->default('review');
            $table->string('reference', 120)->nullable()->unique();
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['educator_id', 'status']);
        });

        Schema::create('finance_settlement_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('settlement_id')->constrained('finance_settlements')->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('finance_stages')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->timestamps();
            $table->unique(['settlement_id', 'stage_id']);
            $table->index('stage_id');
        });

        Schema::create('finance_ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('educator_id')->constrained('educators')->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('finance_stages')->cascadeOnDelete();
            $table->foreignId('settlement_id')->nullable()->constrained('finance_settlements')->nullOnDelete();
            $table->string('entry_key', 160)->unique();
            $table->string('type', 24);
            $table->unsignedBigInteger('credit_cents')->default(0);
            $table->unsignedBigInteger('debit_cents')->default(0);
            $table->string('description', 255);
            $table->timestamps();
            $table->index(['educator_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_ledger_entries');
        Schema::dropIfExists('finance_settlement_items');
        Schema::dropIfExists('finance_settlements');
        Schema::dropIfExists('finance_payments');
        Schema::dropIfExists('finance_stages');
        Schema::dropIfExists('finance_agreements');
    }
};
