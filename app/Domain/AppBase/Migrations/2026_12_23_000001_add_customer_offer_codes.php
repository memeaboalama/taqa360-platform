<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->string('code', 64)->nullable()->after('name');
        });

        $used = [];
        DB::table('offers')->orderBy('id')->get(['id', 'name'])->each(function ($offer) use (&$used): void {
            $base = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) $offer->name) ?: 'OFFER' . $offer->id);
            $code = substr($base, 0, 64);
            $suffix = 0;
            while (isset($used[$code]) || DB::table('promocodes')->whereRaw('UPPER(code) = ?', [$code])->exists()) {
                $suffix++;
                $tail = (string) $offer->id . ($suffix > 1 ? '-' . $suffix : '');
                $code = substr($base, 0, max(1, 63 - strlen($tail))) . '-' . $tail;
            }
            $used[$code] = true;
            DB::table('offers')->where('id', $offer->id)->update(['code' => $code]);
        });

        Schema::table('offers', function (Blueprint $table): void {
            $table->unique('code', 'offers_code_unique');
        });

        Schema::table('web_carts', function (Blueprint $table): void {
            $table->foreignId('offer_id')->nullable()->after('promocode_id')->constrained('offers')->nullOnDelete();
        });

        Schema::table('merchant_orders', function (Blueprint $table): void {
            $table->foreignId('offer_id')->nullable()->after('promocode_id')->constrained('offers')->nullOnDelete();
        });

        DB::table('offers')->select(['id', 'name', 'code'])->orderBy('id')->each(function ($offer): void {
            $legacyCode = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) $offer->name) ?: 'OFFER' . $offer->id);
            foreach (array_unique([$offer->code, $legacyCode]) as $knownCode) {
                DB::table('web_carts')->whereNull('promocode_id')->where('promocode', $knownCode)->update(['offer_id' => $offer->id]);
                DB::table('merchant_orders')->whereNull('promocode_id')->where('promocode', $knownCode)->update(['offer_id' => $offer->id]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('merchant_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('offer_id');
        });
        Schema::table('web_carts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('offer_id');
        });
        Schema::table('offers', function (Blueprint $table): void {
            $table->dropUnique('offers_code_unique');
            $table->dropColumn('code');
        });
    }
};
