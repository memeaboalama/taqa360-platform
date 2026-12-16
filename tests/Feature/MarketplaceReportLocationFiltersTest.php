<?php

namespace Tests\Feature;

use App\Domain\Admin\Actions\Dashboard\District\FetchDistrictAction;
use App\Domain\AppBase\Actions\Location\FetchCitiesAction;
use Application\Marketplace\Livewire\Finance\Reports\Order\Components\Filter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class MarketplaceReportLocationFiltersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'marketplace_report_filters_test',
            'database.connections.marketplace_report_filters_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('marketplace_report_filters_test');

        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->text('title');
            $table->string('status')->default('active');
            $table->integer('priority')->default(1);
        });

        Schema::create('distracts', function (Blueprint $table) {
            $table->id();
            $table->text('title');
            $table->foreignId('city_id');
            $table->string('status')->default('active');
            $table->integer('priority')->default(1);
        });
    }

    public function test_report_can_include_inactive_cities_and_their_districts(): void
    {
        $cityIds = [
            DB::table('cities')->insertGetId(['title' => '{"ar":"الرياض"}', 'status' => 'active']),
            DB::table('cities')->insertGetId(['title' => '{"ar":"جدة"}', 'status' => 'inactive']),
        ];
        DB::table('distracts')->insert([
            ['title' => '{"ar":"حي فعال"}', 'city_id' => $cityIds[0], 'status' => 'active'],
            ['title' => '{"ar":"حي غير فعال"}', 'city_id' => $cityIds[0], 'status' => 'inactive'],
            ['title' => '{"ar":"حي جدة"}', 'city_id' => $cityIds[1], 'status' => 'inactive'],
        ]);

        $this->assertCount(1, app(FetchCitiesAction::class)->handle());
        $this->assertCount(2, app(FetchCitiesAction::class)->handle(['include_inactive' => true]));

        $districtAction = app(FetchDistrictAction::class);
        $this->assertCount(1, $districtAction->all($cityIds[0]));
        $this->assertCount(2, $districtAction->all($cityIds[0], true));
        $this->assertCount(3, $districtAction->all(null, true));
    }

    public function test_report_district_options_follow_the_selected_city(): void
    {
        $cityIds = [
            DB::table('cities')->insertGetId(['title' => '{"ar":"الرياض"}', 'status' => 'active']),
            DB::table('cities')->insertGetId(['title' => '{"ar":"جدة"}', 'status' => 'inactive']),
            DB::table('cities')->insertGetId(['title' => '{"ar":"مكة"}', 'status' => 'active']),
            DB::table('cities')->insertGetId(['title' => '{"ar":"الدمام"}', 'status' => 'active']),
        ];
        for ($number = 5; $number <= 26; $number++) {
            $cityIds[] = DB::table('cities')->insertGetId([
                'title' => json_encode(['ar' => "مدينة {$number}"]),
                'status' => 'active',
            ]);
        }
        $districtIds = [
            DB::table('distracts')->insertGetId([
                'title' => '{"ar":"حي الرياض"}',
                'city_id' => $cityIds[0],
                'status' => 'active',
            ]),
            DB::table('distracts')->insertGetId([
                'title' => '{"ar":"حي الرياض القديم"}',
                'city_id' => $cityIds[0],
                'status' => 'inactive',
            ]),
            DB::table('distracts')->insertGetId([
                'title' => '{"ar":"حي جدة"}',
                'city_id' => $cityIds[1],
                'status' => 'active',
            ]),
        ];

        $filter = Livewire::test(Filter::class);

        $this->assertCount(25, $filter->get('cities'));
        $this->assertTrue($filter->get('hasMoreCities'));
        $this->assertCount(0, $filter->get('districts'));
        $filter->assertSee('الرياض')
            ->assertSee('جدة')
            ->assertSee('مكة')
            ->assertSee('الدمام')
            ->assertDontSee('حي الرياض')
            ->assertDontSee('حي جدة');

        $filter->set('citySearch', 'مدينة 26')->assertSee('مدينة 26');
        $this->assertCount(1, $filter->get('cities'));
        $filter->set('citySearch', '');
        $this->assertCount(25, $filter->get('cities'));

        $filter->call('loadMoreCities');
        $this->assertCount(26, $filter->get('cities'));
        $this->assertFalse($filter->get('hasMoreCities'));

        $filter->call('selectCity', $cityIds[0]);

        $this->assertSame(
            [$districtIds[0], $districtIds[1]],
            collect($filter->get('districts'))->pluck('id')->all()
        );
        $filter->assertSee('حي الرياض')
            ->assertSee('حي الرياض القديم')
            ->assertDontSee('حي جدة');

        $filter->set('districtSearch', 'القديم')->assertSee('حي الرياض القديم');
        $this->assertCount(1, $filter->get('districts'));
        $filter->set('districtSearch', '');
        $this->assertCount(2, $filter->get('districts'));

        $filter->set('district_id', $districtIds[0])->call('filterDistrict');
        $this->assertSame((string) $cityIds[0], (string) $filter->get('filters.city_id'));
        $this->assertSame((string) $districtIds[0], (string) $filter->get('filters.district_id'));

        $filter->call('selectCity', $cityIds[1]);

        $this->assertSame(
            [$districtIds[2]],
            collect($filter->get('districts'))->pluck('id')->all()
        );
        $this->assertNull($filter->get('district_id'));
    }
}
