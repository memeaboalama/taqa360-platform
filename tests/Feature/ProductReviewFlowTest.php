<?php

namespace Tests\Feature;

use App\Application\Ecommerce\Controllers\ProductReviewController;
use App\Domain\MarketPlace\Models\ProductReview;
use App\Domain\User\Models\User;
use Domain\MarketPlace\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProductReviewFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'reviews', 'database.connections.reviews'=>['driver'=>'sqlite','database'=>':memory:']]);
        DB::statement('CREATE TABLE items (id INTEGER PRIMARY KEY, merchant_id INTEGER, status TEXT, stock INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE merchants (id INTEGER, status TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE merchant_branches (id INTEGER, merchant_id INTEGER, status INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE merchant_orders (id INTEGER, user_id INTEGER, status TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE merchant_order_items (id INTEGER, item_id INTEGER, order_id INTEGER)');
        DB::statement('CREATE TABLE product_reviews (id INTEGER PRIMARY KEY, item_id INTEGER, user_id INTEGER, merchant_order_item_id INTEGER, rating INTEGER, title TEXT NOT NULL, comment TEXT NOT NULL, status TEXT, created_at TEXT, updated_at TEXT, UNIQUE(item_id,user_id))');
        DB::statement("INSERT INTO items VALUES (62, 1, 'active', 0, NULL)");
        DB::statement("INSERT INTO merchants VALUES (1, 'active', NULL)");
        DB::statement('INSERT INTO merchant_branches VALUES (1, 1, 1, NULL)');
        DB::statement("INSERT INTO merchant_orders VALUES (1,7,'completed',NULL),(2,8,'pending',NULL)");
        DB::statement('INSERT INTO merchant_order_items VALUES (10,62,1),(11,62,2)');
        $this->actingAs((new User())->forceFill(['id'=>7]));
    }

    private function submit(array $data)
    {
        $request = Request::create('/', 'POST', $data);
        $request->setUserResolver(fn () => auth()->user());

        return app(ProductReviewController::class)->store($request, 62);
    }

    public function test_only_completed_purchases_can_create_and_edit_one_moderated_review(): void
    {
        $this->assertTrue(ProductReview::formData(62)['canReview']);
        $this->submit(['rating'=>5]);
        $review = ProductReview::firstOrFail();
        $this->assertSame('', $review->comment);
        $this->assertSame('', $review->title);
        $this->assertSame('pending', $review->status);
        $this->assertEquals(10, $review->merchant_order_item_id);
        $html = view('ecommerce::pages.product.partials.reviews', [
            'product' => (object) ['id'=>62, 'title'=>'Test', 'image_path'=>'', 'reviews'=>collect()],
            'errors' => new \Illuminate\Support\ViewErrorBag(),
        ])->render();
        $this->assertStringContainsString(__('ecommerce::reviews.saved_pending', ['rating'=>5]), $html);
        $this->assertStringNotContainsString(__('ecommerce::ecommerce.no_reviews_yet'), $html);
        $review->update(['status'=>'approved']);
        $this->assertEquals(5, Item::withReviewSummary()->first()->rate);
        $this->submit(['rating'=>5]);
        $this->assertSame('approved', $review->fresh()->status);
        $this->submit(['rating'=>4, 'comment'=>'جيد']);
        $this->assertEquals(1, ProductReview::count());
        $this->assertSame('pending', $review->fresh()->status);
        $this->assertEquals(0, Item::withReviewSummary()->first()->reviews_count);
        $this->submit(['rating'=>3,'comment'=>str_repeat('ج',500)]);
        $this->assertSame(500, mb_strlen($review->fresh()->comment));
        $this->actingAs((new User())->forceFill(['id'=>8]));
        $this->assertFalse(ProductReview::formData(62)['canReview']);
        $this->submit(['rating'=>1, 'user_id'=>7, 'status'=>'approved']);
        $this->assertSame(1, ProductReview::count());
        $this->assertSame(3, $review->fresh()->rating);
    }

    public function test_form_and_public_distribution_use_only_approved_reviews(): void
    {
        $product = (object) ['id'=>62,'title'=>'Test','image_path'=>'','reviews'=>collect()];
        foreach ([5,5,4,1] as $i=>$rating) {
            $entry = (new ProductReview())->forceFill(['rating'=>$rating, 'status'=>$i===3?'pending':'approved',
                'comment'=>$i===3?'hidden-test':'<b>public</b>', 'merchant_order_item_id'=>10]);
            $entry->setRelation('user', null);
            $product->reviews->push($entry);
        }
        foreach (['ar','en'] as $locale) {
            app()->setLocale($locale);
            $html = view('ecommerce::pages.product.partials.reviews', ['product'=>$product, 'errors'=>new \Illuminate\Support\ViewErrorBag()])->render();
            $this->assertStringContainsString('4.7', $html);
            $this->assertStringContainsString('value="2" max="3"', $html);
            $this->assertStringNotContainsString('hidden-test', $html);
            $this->assertStringContainsString('&lt;b&gt;public&lt;/b&gt;', $html);
            $this->assertSame(5, substr_count($html, 'type="radio"'));
            $this->assertStringNotContainsString(' checked', $html);
            $this->assertStringNotContainsString('name="title"', $html);
            $this->assertStringContainsString('maxlength="500"', $html);
        }
    }

    public function test_admin_can_hide_a_published_review_and_cannot_approve_stale_text(): void
    {
        $this->submit(['rating'=>5, 'comment'=>'Original']);
        $review = ProductReview::firstOrFail();
        $old = $review->moderationToken();
        $this->submit(['rating'=>4, 'comment'=>'Updated']);
        $this->actingAs((new \Domain\Admin\Models\Admin())->forceFill(['id'=>1,'type'=>'admin']), 'admin');
        $controller = app(\App\Application\Admin\Controllers\ProductReviewsController::class);
        request()->merge(['version'=>$old]);
        try {
            $controller->approve($review);
            $this->fail('A stale review was approved');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        request()->merge(['version'=>$review->refresh()->moderationToken()]);
        $controller->approve($review);
        $this->assertEquals(4, Item::withReviewSummary()->first()->rate);
        request()->merge(['version'=>$review->refresh()->moderationToken()]);
        $controller->reject($review);
        $this->assertSame(0, ProductReview::approved()->count());
    }

    public function test_guest_note_precedes_reviews_and_disappears_after_login(): void
    {
        $product = (object) ['id'=>62,'title'=>'Test','image_path'=>'','reviews'=>collect()];
        $render = fn () => view('ecommerce::pages.product.partials.reviews', [
            'product'=>$product, 'errors'=>new \Illuminate\Support\ViewErrorBag(),
        ])->render();
        $this->assertStringNotContainsString('cr-login-note', $render());
        $this->actingAs((new User())->forceFill(['id'=>8]));
        $pending = $render();
        $this->assertSame(1, substr_count($pending, 'class="cr-card"'));
        $this->assertStringContainsString(__('ecommerce::ecommerce.product_review_purchase_required'), $pending);
        $this->assertStringNotContainsString('name="rating"', $pending);
        auth()->forgetGuards();
        $html = $render();
        $this->assertStringContainsString('cr-login-note', $html);
        $this->assertLessThan(strpos($html, 'id="cr-heading"'), strpos($html, 'cr-login-note'));
        $this->assertStringNotContainsString('id="review-form"', $html);
    }

    public function test_invalid_values_are_rejected(): void
    {
        foreach ([[], ['rating'=>0], ['rating'=>6], ['rating'=>2.5], ['rating'=>1,'comment'=>str_repeat('ج',501)]] as $data) {
            try {
                $this->submit($data);
                $this->fail('Invalid review was accepted');
            } catch (ValidationException $error) {
                $this->assertNotEmpty($error->errors());
            }
        }
        $this->assertSame(0, ProductReview::count());
    }
}
