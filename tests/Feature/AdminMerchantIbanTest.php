<?php

namespace Tests\Feature;

use App\Domain\AppBase\Models\Setting\Currency;
use App\Domain\MarketPlace\Models\MerchantIban;
use App\Domain\MarketPlace\Models\MerchantBankAccountRequest;
use App\Domain\MarketPlace\Services\BankAccountRequestService;
use Domain\MarketPlace\Models\Merchant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminMerchantIbanTest extends TestCase
{
    public function test_admin_can_review_and_approve_a_merchant_iban_request(): void
    {
        [$merchant, $country, $currency] = $this->createTestMerchant();
        Storage::fake('local');
        Notification::fake();

        try {
            $request = app(BankAccountRequestService::class)->submitRequest(
                $merchant->id,
                ['bank_name' => 'Test Bank', 'beneficiary_full_name' => 'Test Beneficiary', 'iban' => 'SA0380000000608010167519'],
                UploadedFile::fake()->image('iban.png', 250, 250),
                'merchant',
                $merchant->id
            );
            app(BankAccountRequestService::class)->approveRequest($request->id, 901, true);

            $this->assertSame(MerchantBankAccountRequest::STATUS_APPROVED, $request->fresh()->status);
            $this->assertSame('SA0380000000608010167519', $merchant->approvedIban()->value('iban'));
        } finally {
            $this->deleteTestMerchant($merchant, $country, $currency);
        }
    }

    public function test_accepting_a_requested_iban_replaces_the_current_record_and_clears_the_request(): void
    {
        [$merchant, $country, $currency] = $this->createTestMerchant();
        Storage::fake('local');
        Notification::fake();
        $currentFile = 'private/merchant-iban-certificates/current.pdf';

        $current = MerchantIban::create([
            'merchant_id' => $merchant->id,
            'bank_name' => 'Old Bank',
            'beneficiary_full_name' => 'Old Beneficiary',
            'iban' => 'SA0380000000608010167519',
            'is_temp' => 0,
            'is_active' => true,
            'iban_file' => $currentFile,
        ]);

        try {
            $requestedIban = 'SA0380000000608010167519';
            $request = app(BankAccountRequestService::class)->submitRequest(
                $merchant->id,
                ['bank_name' => 'New Bank', 'beneficiary_full_name' => 'New Beneficiary', 'iban' => $requestedIban, 'change_reason' => 'Update company bank details'],
                UploadedFile::fake()->image('new-iban.png', 250, 250),
                'merchant',
                $merchant->id
            );
            app(BankAccountRequestService::class)->approveRequest($request->id, 902, true);

            $this->assertDatabaseHas('merchant_ibans', [
                'merchant_id' => $merchant->id,
                'is_temp' => 0,
                'bank_name' => 'New Bank',
                'beneficiary_full_name' => 'New Beneficiary',
                'iban' => $requestedIban,
                'is_active' => true,
            ]);
            $this->assertDatabaseHas('merchant_ibans', ['id' => $current->id, 'is_active' => false]);
        } finally {
            $this->deleteTestMerchant($merchant, $country, $currency);
        }
    }

    private function createTestMerchant(): array
    {
        $currency = Currency::create([
            'title' => ['en' => 'Test Currency', 'ar' => 'عملة اختبار'],
            'iso' => 'tst',
        ]);
        $countryId = DB::table('countries')->insertGetId([
            'title' => json_encode(['en' => 'Test Country', 'ar' => 'بلد اختبار']),
            'iso' => 'tst',
            'uuid' => (string) Str::uuid(),
            'currency_id' => $currency->id,
            'vat' => 0,
            'status' => 'active',
            'priority' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $merchant = Merchant::create(['country_id' => $countryId, 'status' => 'active']);

        return [$merchant, $countryId, $currency->id];
    }

    private function deleteTestMerchant(Merchant $merchant, int $countryId, int $currencyId): void
    {
        DB::table('merchant_bank_account_logs')->where('merchant_id', $merchant->id)->delete();
        DB::table('merchant_bank_account_requests')->where('merchant_id', $merchant->id)->delete();
        DB::table('merchant_ibans')->where('merchant_id', $merchant->id)->delete();
        DB::table('merchants')->where('id', $merchant->id)->delete();
        DB::table('countries')->where('id', $countryId)->delete();
        DB::table('currencies')->where('id', $currencyId)->delete();
    }
}
