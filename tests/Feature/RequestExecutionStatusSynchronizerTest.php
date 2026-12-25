<?php

namespace Tests\Feature;

use Domain\Project\Services\RequestExecutionStatusSynchronizer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RequestExecutionStatusSynchronizerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'request_status_sync_test',
            'database.connections.request_status_sync_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('request_status_sync_test');

        Schema::create('educational_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('status');
            $table->string('execution_status');
            $table->timestamps();
        });
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('educational_request_id')->nullable();
        });
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->string('status');
        });
        Schema::create('assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('task_id');
            $table->string('status');
            $table->timestamp('deleted_at')->nullable();
        });
        Schema::create('request_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('educational_request_id');
            $table->string('activity_type');
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->text('reason')->nullable();
            $table->string('actor_name')->nullable();
            $table->timestamps();
        });

        DB::table('educational_requests')->insert([
            'id' => 5,
            'status' => 'approved',
            'execution_status' => 'assigned',
        ]);
        DB::table('projects')->insert(['id' => 10, 'educational_request_id' => 5]);
        DB::table('tasks')->insert([
            ['id' => 20, 'project_id' => 10, 'status' => 'in_progress'],
            ['id' => 21, 'project_id' => 10, 'status' => 'pending'],
        ]);
    }

    public function test_request_status_follows_actual_task_progress_and_requires_all_tasks_to_finish(): void
    {
        $synchronizer = app(RequestExecutionStatusSynchronizer::class);

        $synchronizer->syncForProject(10);
        $this->assertSame('in-progress', DB::table('educational_requests')->where('id', 5)->value('execution_status'));
        $this->assertSame('fulfillment', DB::table('request_activity_logs')->value('activity_type'));

        DB::table('tasks')->where('id', 20)->update(['status' => 'completed']);
        $synchronizer->syncForProject(10);
        $this->assertSame('in-progress', DB::table('educational_requests')->where('id', 5)->value('execution_status'));

        DB::table('tasks')->where('id', 21)->update(['status' => 'completed']);
        $synchronizer->syncForProject(10);
        $this->assertSame('completed', DB::table('educational_requests')->where('id', 5)->value('execution_status'));
        $this->assertSame(2, DB::table('request_activity_logs')->count());
    }
}
