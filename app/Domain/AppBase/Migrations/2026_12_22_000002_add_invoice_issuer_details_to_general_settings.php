<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('general_settings', function (Blueprint $table) {
            $table->string('invoice_issuer_name')->nullable();
            $table->text('invoice_issuer_address')->nullable();
            $table->string('invoice_issuer_tax_number', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('general_settings', function (Blueprint $table) {
            $table->dropColumn([
                'invoice_issuer_name',
                'invoice_issuer_address',
                'invoice_issuer_tax_number',
            ]);
        });
    }
};
