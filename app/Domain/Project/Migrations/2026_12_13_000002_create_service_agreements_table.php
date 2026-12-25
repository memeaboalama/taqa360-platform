<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_agreements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('finance_agreement_id')->unique()->constrained('finance_agreements')->cascadeOnDelete();
            $table->text('scope');
            $table->text('deliverables')->nullable();
            $table->date('deadline')->nullable();
            $table->text('exclusions')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });

        DB::table('finance_agreements')->orderBy('id')->get()->each(function (object $agreement): void {
            DB::table('service_agreements')->insert([
                'finance_agreement_id' => $agreement->id,
                'scope' => $agreement->scope,
                'deliverables' => null,
                'deadline' => DB::table('finance_stages')
                    ->where('agreement_id', $agreement->id)
                    ->max('due_date'),
                'exclusions' => null,
                'created_by' => $agreement->created_by,
                'created_at' => $agreement->created_at,
                'updated_at' => $agreement->updated_at,
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_agreements');
    }
};
