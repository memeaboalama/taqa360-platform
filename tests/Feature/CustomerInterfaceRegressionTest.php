<?php

namespace Tests\Feature;

use App\Domain\MarketPlace\Repositories\Merchant\ItemRepository;
use Domain\MarketPlace\Models\Item;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerInterfaceRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'customer_ui', 'database.connections.customer_ui' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
    }

    public function test_merchant_and_home_cards_use_the_same_approved_reviews(): void
    {
        DB::statement('CREATE TABLE items (id INTEGER, merchant_id INTEGER, status TEXT, stock INTEGER, created_at TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE merchants (id INTEGER, status TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE merchant_branches (id INTEGER, merchant_id INTEGER, status INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE product_reviews (item_id INTEGER, rating INTEGER, status TEXT)');
        DB::statement("INSERT INTO items VALUES (62, 1, 'active', 2, NULL, NULL)");
        DB::statement("INSERT INTO merchants VALUES (1, 'active', NULL)");
        DB::statement('INSERT INTO merchant_branches VALUES (1, 1, 1, NULL)');
        DB::statement("INSERT INTO product_reviews VALUES (62, 5, 'approved'), (62, 1, 'pending')");
        $repository = new class(new Item()) extends ItemRepository {
            public function filterMerchantItems(array $filters = [], int $merchant_id = 0, array $with = []): \Illuminate\Database\Eloquent\Builder
            {
                // Skip unrelated product images and categories in the in-memory fixture.
                return parent::filterMerchantItems($filters, $merchant_id, []);
            }
        };
        $home = $repository->storefrontQuery()->firstOrFail();
        $merchant = $repository->getFilteredItems(['paginated' => true], 1)->first();
        $this->assertEquals(1, $merchant->reviews_count);
        $this->assertEquals(5, $merchant->rate);
        $this->assertSame($home->reviews_count, $merchant->reviews_count);
        $this->assertSame($home->rate, $merchant->rate);
        DB::table('product_reviews')->delete();
        $this->assertEquals(0, $repository->getFilteredItems([], 1)->first()->reviews_count);
    }

    public function test_checkout_redisplays_escaped_delivery_notes(): void
    {
        request()->setLaravelSession(session()->driver());
        session()->flashInput(['note' => 'Door <3> & bell']);
        foreach (['checkout', '_checkout'] as $template) {
            $source = file_get_contents(app_path("Application/Ecommerce/resources/views/pages/checkout/$template.blade.php"));
            $this->assertSame(1, preg_match('/<textarea [^>]*name="note".*?<\/textarea>/s', $source, $matches));
            $this->assertStringContainsString('>Door &lt;3&gt; &amp; bell</textarea>', Blade::render($matches[0]));
        }
    }

    public function test_academic_form_has_full_review_and_edit_controls_in_both_languages(): void
    {
        DB::statement('CREATE TABLE academic_majors (id INTEGER, name TEXT, deleted_at TEXT)');
        config(['app.brand' => 'huloolcom']);
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            $html = view('ecommerce::partials.service-request-form', [
                'platformBrand' => config('brand.brands.huloolcom'),
            ])->render();
            $this->assertStringContainsString(__('ecommerce::ecommerce.sr_academic_details'), $html);
            $this->assertStringNotContainsString(__('ecommerce::ecommerce.sr_page_step_details'), $html);
            foreach (['title', 'service', 'education', 'major', 'budget', 'urgency', 'description', 'notes'] as $field) {
                $this->assertStringContainsString('data-review-value="'.$field.'"', $html);
            }
            $this->assertSame(2, substr_count($html, 'data-review-edit="'));
        }
    }
}
