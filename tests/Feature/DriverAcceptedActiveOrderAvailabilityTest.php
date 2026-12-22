<?php

namespace Tests\Feature;

use Domain\Driver\Models\Driver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DriverAcceptedActiveOrderAvailabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'driver_availability_test',
            'database.connections.driver_availability_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('driver_availability_test');

        Schema::create('drivers', function (Blueprint $table): void {
            $table->id();
        });

        Schema::create('merchant_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('driver_id')->nullable();
            $table->string('status');
        });

        Schema::create('driver_collection_failure_reports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('status');
        });

        Schema::create('merchant_order_history', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('action');
            $table->string('changeable_type');
            $table->unsignedBigInteger('changeable_id');
            $table->softDeletes();
        });
    }

    public function test_unaccepted_assignments_do_not_make_a_driver_unavailable(): void
    {
        DB::table('drivers')->insert([['id' => 10], ['id' => 20]]);
        DB::table('merchant_orders')->insert([
            ['id' => 101, 'driver_id' => 10, 'status' => 'confirmed'],
            ['id' => 102, 'driver_id' => 10, 'status' => 'ready'],
            ['id' => 103, 'driver_id' => 10, 'status' => 'started-work'],
            ['id' => 201, 'driver_id' => 20, 'status' => 'started-work'],
        ]);
        DB::table('merchant_order_history')->insert([
            [
                'id' => 1,
                'order_id' => 103,
                'action' => 'driver-accept',
                'changeable_type' => Driver::class,
                'changeable_id' => 10,
            ],
            [
                'id' => 2,
                'order_id' => 103,
                'action' => 'driver-assign-manually',
                'changeable_type' => 'Admin',
                'changeable_id' => 1,
            ],
            [
                'id' => 3,
                'order_id' => 201,
                'action' => 'driver-accept',
                'changeable_type' => Driver::class,
                'changeable_id' => 20,
            ],
        ]);

        $availableDriverIds = Driver::query()
            ->whereDoesntHave('acceptedActiveOrders')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $this->assertSame([10], $availableDriverIds);
    }
}
