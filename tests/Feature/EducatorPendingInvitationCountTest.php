<?php

namespace Tests\Feature;

use App\Application\Educator\Controllers\Api\DashboardController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EducatorPendingInvitationCountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'educator_invitation_count_test',
            'database.connections.educator_invitation_count_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('educator_invitation_count_test');

        Schema::create('assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('assigned_to');
            $table->string('assigned_type');
            $table->string('status');
            $table->timestamp('deleted_at')->nullable();
        });
    }

    public function test_dashboard_invitation_count_excludes_other_pending_assignment_types(): void
    {
        DB::table('assignments')->insert([
            ['assigned_to' => 17, 'assigned_type' => 'invitation', 'status' => 'pending', 'deleted_at' => null],
            ['assigned_to' => 17, 'assigned_type' => 'invitation', 'status' => 'pending', 'deleted_at' => null],
            ['assigned_to' => 17, 'assigned_type' => 'invitation', 'status' => 'pending', 'deleted_at' => null],
            ['assigned_to' => 17, 'assigned_type' => 'direct', 'status' => 'pending', 'deleted_at' => null],
            ['assigned_to' => 17, 'assigned_type' => 'from_bid', 'status' => 'pending', 'deleted_at' => null],
            ['assigned_to' => 17, 'assigned_type' => 'invitation', 'status' => 'accepted', 'deleted_at' => null],
            ['assigned_to' => 17, 'assigned_type' => 'invitation', 'status' => 'pending', 'deleted_at' => now()],
        ]);

        $method = new \ReflectionMethod(DashboardController::class, 'getPendingAssignmentsCount');
        $method->setAccessible(true);

        $this->assertSame(
            3,
            $method->invoke(new DashboardController(), (object) ['id' => 17])
        );
    }
}
