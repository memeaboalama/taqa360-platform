<?php

namespace Tests\Feature;

use App\Domain\AppBase\Models\AdProductContent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdProductContentScheduleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('ad_placements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('page_id');
            $table->softDeletes();
        });
        DB::table('ad_placements')->insert(['id' => 1, 'page_id' => 9]);

        Schema::create('ad_product_contents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('placement_id');
            $table->unsignedBigInteger('product_id');
            $table->string('group_key')->nullable();
            $table->dateTime('start_date')->nullable();
            $table->dateTime('end_date')->nullable();
            $table->string('status');
            $table->softDeletes();
        });

        DB::table('ad_product_contents')->insert([
            [
                'id' => 1,
                'placement_id' => 1,
                'product_id' => 101,
                'status' => 'active',
                'start_date' => now()->subDays(2),
                'end_date' => now()->subDay(),
            ],
            [
                'id' => 2,
                'placement_id' => 1,
                'product_id' => 102,
                'status' => 'active',
                'start_date' => now()->subDay(),
                'end_date' => now()->addDays(8),
            ],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('ad_product_contents');
        Schema::dropIfExists('ad_placements');

        parent::tearDown();
    }

    public function test_expired_product_content_is_excluded_and_extended_content_is_included(): void
    {
        $visibleProductIds = AdProductContent::query()
            ->active()
            ->withinSchedule()
            ->pluck('product_id')
            ->all();

        $this->assertSame([102], $visibleProductIds);
    }

    public function test_product_content_update_clears_storefront_cache_keys_for_its_placement(): void
    {
        foreach (['ar', 'en'] as $locale) {
            Cache::shouldReceive('forget')->once()->with("home_page_data_{$locale}");
            Cache::shouldReceive('forget')->once()->with("home_page_data_storefront_v7_{$locale}");
            Cache::shouldReceive('forget')->once()->with("ecommerce_home_product_sections_storefront_v2_{$locale}");
        }
        Cache::shouldReceive('forget')->once()->with('ecommerce_sections_9');

        AdProductContent::forgetStorefrontCachesForPlacement(1);
    }
}
