<?php

namespace Tests\Feature;

use App\Application\Admin\Controllers\Api\ReportsController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminReportsApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'admin_reports_test',
            'database.connections.admin_reports_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('admin_reports_test');

        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->string('status');
            $table->decimal('budget', 12, 2)->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('educators', function (Blueprint $table): void {
            $table->id();
            $table->string('uuid');
            $table->string('name');
            $table->decimal('rating', 3, 2)->default(0);
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('finance_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('amount_cents');
            $table->string('status');
        });

        Route::get('/_test/admin/reports/summary', [ReportsController::class, 'summary']);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('finance_payments');
        Schema::dropIfExists('educators');
        Schema::dropIfExists('projects');
        DB::purge('admin_reports_test');

        parent::tearDown();
    }

    public function test_reports_are_aggregated_from_current_database_records(): void
    {
        DB::table('projects')->insert([
            ['status' => 'pending', 'budget' => 1000, 'deleted_at' => null],
            ['status' => 'pending', 'budget' => 3000, 'deleted_at' => null],
            ['status' => 'completed', 'budget' => null, 'deleted_at' => null],
            ['status' => 'canceled', 'budget' => 500, 'deleted_at' => null],
            ['status' => 'completed', 'budget' => 100000, 'deleted_at' => now()],
        ]);

        DB::table('educators')->insert([
            ['uuid' => 'educator-1', 'name' => 'Top educator', 'rating' => 5.00, 'deleted_at' => null],
            ['uuid' => 'educator-2', 'name' => 'Second educator', 'rating' => 4.90, 'deleted_at' => null],
            ['uuid' => 'educator-3', 'name' => 'Third educator', 'rating' => 4.80, 'deleted_at' => null],
            ['uuid' => 'educator-4', 'name' => 'Fourth educator', 'rating' => 4.70, 'deleted_at' => null],
            ['uuid' => 'educator-5', 'name' => 'Fifth educator', 'rating' => 4.60, 'deleted_at' => null],
            ['uuid' => 'educator-6', 'name' => 'Outside top five', 'rating' => 4.50, 'deleted_at' => null],
            ['uuid' => 'educator-deleted', 'name' => 'Deleted educator', 'rating' => 5.00, 'deleted_at' => now()],
        ]);

        DB::table('finance_payments')->insert([
            ['amount_cents' => 125000, 'status' => 'confirmed'],
            ['amount_cents' => 30000, 'status' => 'confirmed'],
            ['amount_cents' => 900000, 'status' => 'pending'],
            ['amount_cents' => 50000, 'status' => 'rejected'],
        ]);

        $response = $this->getJson('/_test/admin/reports/summary')
            ->assertOk()
            ->assertJsonPath('data.projectsByStatus.PENDING', 2)
            ->assertJsonPath('data.projectsByStatus.COMPLETED', 1)
            ->assertJsonPath('data.projectsByStatus.CANCELED', 1);

        $this->assertSame(
            ['educator-1', 'educator-2', 'educator-3', 'educator-4', 'educator-5'],
            array_column($response->json('data.topEducators'), 'id')
        );
        $this->assertEquals(1550.0, $response->json('data.totalConfirmedCollections'));
        $this->assertEquals(1500.0, $response->json('data.averageProjectValue'));
    }

    public function test_reports_summary_route_is_registered_and_requires_admin_authentication(): void
    {
        $route = Route::getRoutes()->match(Request::create('/api/v1/admin/reports/summary', 'GET'));

        $this->assertSame(ReportsController::class . '@summary', $route->getActionName());
        $this->assertContains('auth:admin-api', $route->gatherMiddleware());
    }
}
