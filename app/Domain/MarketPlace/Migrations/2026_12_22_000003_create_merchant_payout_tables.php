<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_payout_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 40);
            $table->string('beneficiary_name');
            $table->text('beneficiary_account');
            $table->date('payout_date');
            $table->string('reference')->nullable();
            $table->string('proof_path')->nullable();
            $table->string('status', 24)->default('pending_approval');
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['merchant_id', 'status', 'payout_date']);
        });

        Schema::create('merchant_payout_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->constrained('merchant_payout_batches')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('merchant_orders')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();
            $table->unique(['batch_id', 'order_id']);
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_payout_items');
        Schema::dropIfExists('merchant_payout_batches');
    }
};
