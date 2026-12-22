<?php

namespace Tests\Feature\Cart;

use App\Domain\MarketPlace\Models\Favorite;
use App\Domain\User\Models\User;
use Domain\MarketPlace\Models\Item;
use Domain\MarketPlace\Models\Merchant;
use App\Domain\AppBase\Models\Setting\Currency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class WishlistPageHtmlSmokeTest extends TestCase
{
    public function test_wishlist_page_scripts_are_valid_javascript(): void
    {
        $user = User::factory()->create();
        $currency = Currency::create(['title' => ['en' => 'Wishlist test currency', 'ar' => 'عملة اختبار'], 'iso' => 'wlt']);
        $countryId = DB::table('countries')->insertGetId([
            'title' => json_encode(['en' => 'Wishlist test country', 'ar' => 'بلد اختبار']),
            'iso' => 'wlt', 'uuid' => (string) Str::uuid(), 'currency_id' => $currency->id,
            'vat' => 0, 'status' => 'active', 'priority' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $merchant = Merchant::create(['country_id' => $countryId, 'status' => 'active']);
        $this->createActiveBranch($merchant->id);
        $item = Item::create([
            'title' => 'JS smoke item',
            'description' => 'JS smoke item',
            'merchant_id' => $merchant->id,
            'default_price' => 5,
            'stock' => 3,
            'status' => 'active',
        ]);
        Favorite::create(['user_id' => $user->id, 'item_id' => $item->id, 'merchant_id' => $merchant->id]);

        $html = $this->actingAs($user)->get(route('wishlist.index'))->assertOk()->getContent();

        preg_match_all('#<script(?![^>]*\bsrc=)[^>]*>(.*?)</script>#s', $html, $matches);
        $this->assertNotEmpty($matches[1], 'no inline scripts found');

        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wishlist_js_check';
        if (!is_dir($tmp)) {
            mkdir($tmp, 0777, true);
        }

        foreach ($matches[1] as $i => $js) {
            if (trim($js) === '') {
                continue;
            }
            $file = $tmp . DIRECTORY_SEPARATOR . 'block_' . $i . '.js';
            file_put_contents($file, $js);
            exec('node --check ' . escapeshellarg($file) . ' 2>&1', $out, $code);
            $this->assertSame(0, $code, 'script block #' . $i . " failed syntax check:\n" . implode("\n", $out));
        }

        // cleanup
        \DB::table('favorites')->where('user_id', $user->id)->delete();
        $user->forceDelete();
        \DB::table('items')->where('id', $item->id)->delete();
        \DB::table('merchant_branches')->where('merchant_id', $merchant->id)->delete();
        \DB::table('merchants')->where('id', $merchant->id)->delete();
        \DB::table('countries')->where('id', $countryId)->delete();
        \DB::table('currencies')->where('id', $currency->id)->delete();
    }

    private function createActiveBranch(int $merchantId): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('merchant_branches')->insert([
            'merchant_id' => $merchantId, 'city_id' => 1, 'distract_id' => 1,
            'status' => 1, 'type' => 'fixed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }
}
