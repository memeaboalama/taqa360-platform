<?php

namespace Tests\Feature;

use App\Domain\Admin\Actions\Dashboard\District\FetchDistrictAction;
use App\Domain\AppBase\Actions\Location\FetchCitiesAction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
}
