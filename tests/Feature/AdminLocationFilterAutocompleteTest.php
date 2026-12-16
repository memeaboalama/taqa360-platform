<?php

namespace Tests\Feature;

use Domain\Admin\Actions\Dashboard\Merchant\FetchMerchants;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;
use Application\Admin\Livewire\Merchant\Table\Filter as MerchantFilter;
use Application\Admin\Livewire\Order\Table\Filter as OrderFilter;

class AdminLocationFilterAutocompleteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'admin_location_filters_test',
            'database.connections.admin_location_filters_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('admin_location_filters_test');

        foreach (['cities', 'distracts', 'regions'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) use ($tableName): void {
                $table->id();
                $table->text('title');
                $table->string('status')->default('active');
                $table->integer('priority')->default(1);
                if ($tableName === 'distracts') {
                    $table->unsignedBigInteger('city_id');
                }
            });
        }

        $fetchMerchants = \Mockery::mock(FetchMerchants::class);
        $fetchMerchants->shouldReceive('fetchCollection')->andReturn(new Collection());
        app()->instance(FetchMerchants::class, $fetchMerchants);
    }

    public function test_admin_order_location_options_search_and_load_more(): void
    {
        for ($number = 1; $number <= 27; $number++) {
            DB::table('cities')->insert([
                'title' => json_encode(['ar' => "مدينة {$number}", 'en' => "City {$number}"]),
            ]);
            DB::table('distracts')->insert([
                'title' => json_encode(['ar' => "حي {$number}", 'en' => "District {$number}"]),
                'city_id' => 1,
            ]);
        }

        $filter = Livewire::test(OrderFilter::class);

        $this->assertCount(25, $filter->get('cities'));
        $this->assertCount(25, $filter->get('districts'));
        $this->assertTrue($filter->get('hasMoreCities'));
        $this->assertTrue($filter->get('hasMoreDistricts'));

        $filter->set('citySearch', 'مدينة 27')
            ->assertSee('مدينة 27');
        $this->assertCount(1, $filter->get('cities'));

        $filter->set('districtSearch', 'حي 27')
            ->assertSee('حي 27');
        $this->assertCount(1, $filter->get('districts'));

        $filter->set('citySearch', '')
            ->call('loadMoreCities');
        $this->assertCount(27, $filter->get('cities'));
        $this->assertFalse($filter->get('hasMoreCities'));
        $filter->set('city_id', 1)->call('filterCity');
        $this->assertSame(1, $filter->get('filters.city_id'));

        $filter->set('districtSearch', '')
            ->call('loadMoreDistricts');
        $this->assertCount(27, $filter->get('districts'));
        $this->assertFalse($filter->get('hasMoreDistricts'));
        $filter->set('district_id', 1)->call('filterDistrict');
        $this->assertSame(1, $filter->get('filters.district_id'));
    }

    public function test_admin_merchant_location_options_search_regions_and_cities(): void
    {
        for ($number = 1; $number <= 27; $number++) {
            DB::table('cities')->insert([
                'title' => json_encode(['ar' => "مدينة {$number}", 'en' => "City {$number}"]),
            ]);
            DB::table('regions')->insert([
                'title' => json_encode(['ar' => "منطقة {$number}", 'en' => "Region {$number}"]),
            ]);
        }

        $filter = Livewire::test(MerchantFilter::class);

        $this->assertCount(25, $filter->get('cities'));
        $this->assertCount(25, $filter->get('regions'));
        $this->assertTrue($filter->get('hasMoreCities'));
        $this->assertTrue($filter->get('hasMoreRegions'));

        $filter->set('citySearch', 'مدينة 27')
            ->assertSee('مدينة 27');
        $this->assertCount(1, $filter->get('cities'));

        $filter->set('regionSearch', 'منطقة 27')
            ->assertSee('منطقة 27');
        $this->assertCount(1, $filter->get('regions'));

        $filter->set('regionSearch', '')
            ->call('loadMoreRegions');
        $this->assertCount(27, $filter->get('regions'));
        $this->assertFalse($filter->get('hasMoreRegions'));

        $filter->set('city_id', 1)->call('filterCity');
        $this->assertSame(1, $filter->get('filters.city_id'));
        $filter->set('region_id', 1)->call('filterRegion');
        $this->assertSame(1, $filter->get('filters.region_id'));
    }
}
