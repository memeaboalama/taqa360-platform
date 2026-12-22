<?php

namespace Tests\Feature;

use App\Rules\DriverBirthDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class DriverSafetyRegressionTest extends TestCase
{
    public function test_driver_must_have_reached_eighteenth_birthday_in_riyadh(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 21:01:00', 'UTC'));
        $this->assertSame('2008-12-21', DriverBirthDate::latest());
        foreach (['2008-12-21', '2008-12-20', '1992-02-29'] as $value) {
            $this->assertTrue(Validator::make(['dob'=>$value], ['dob'=>['required', new DriverBirthDate()]])->passes());
        }
        foreach (['2008-12-22', '2027-01-21', '2007-02-29', 'yesterday', '', null] as $value) {
            $this->assertFalse(Validator::make(['dob'=>$value], ['dob'=>['required', new DriverBirthDate()]])->passes());
        }
        $this->travelTo(Carbon::parse('2028-02-29 12:00:00', 'Asia/Riyadh'));
        $this->assertSame('2010-02-28', DriverBirthDate::latest());
    }

    public function test_repair_restores_missing_tables_and_retains_driver_records_on_repeated_runs(): void
    {
        config(['database.default'=>'driver_repair', 'database.connections.driver_repair'=>[
            'driver'=>'sqlite', 'database'=>':memory:',
        ]]);
        foreach (['drivers','admins','merchant_orders','order_settlements'] as $table) {
            DB::statement("CREATE TABLE $table (id INTEGER PRIMARY KEY)");
            DB::table($table)->insert(['id'=>1]);
        }
        DB::statement('CREATE TABLE driver_collection_failure_reports (id INTEGER PRIMARY KEY, driver_id INTEGER, status TEXT)');
        DB::table('driver_collection_failure_reports')->insert(['id'=>1,'driver_id'=>1,'status'=>'open']);
        $repair = require app_path('Domain/MarketPlace/Migrations/2026_12_21_000002_repair_driver_report_and_settlement_schema.php');
        $repair->up();
        $this->assertSame('collection', DB::table('driver_collection_failure_reports')->value('failure_type'));
        $this->assertTrue(Schema::hasColumns('order_settlements',['batch_id','supply_date']));
        DB::table('order_settlement_histories')->insert(['settlement_id'=>1,'action'=>'submitted','status_to'=>'pending_review','created_at'=>now(),'snapshot'=>'{}']);
        DB::table('driver_collection_failure_report_histories')->insert(['report_id'=>1,'action'=>'reported','status_to'=>'open','created_at'=>now()]);
        $repair->up();
        $this->assertSame(1, DB::table('order_settlement_histories')->count());
        $this->assertSame(1, DB::table('driver_collection_failure_report_histories')->count());
        $this->assertSame('open', DB::table('driver_collection_failure_reports')->value('status'));
    }
}
