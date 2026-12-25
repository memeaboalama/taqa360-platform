<?php

namespace Tests\Unit;

use App\Application\Project\Requests\Task\StoreTaskRequest;
use App\Application\Project\Requests\Task\UpdateTaskRequest;
use Domain\Project\Models\Task;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class TaskDeadlineValidationTest extends TestCase
{
    public function test_task_deadline_must_be_a_valid_iso_date_after_today_for_create_and_update(): void
    {
        foreach ([new StoreTaskRequest(), new UpdateTaskRequest()] as $request) {
            $rules = ['deadline' => $request->rules()['deadline']];

            $this->assertFalse(Validator::make(['deadline' => '0001-11-30'], $rules)->passes());
            $this->assertFalse(Validator::make(['deadline' => '2026-02-30'], $rules)->passes());
            $this->assertFalse(Validator::make(['deadline' => now()->toDateString()], $rules)->passes());
            $this->assertTrue(Validator::make(['deadline' => now()->addDay()->toDateString()], $rules)->passes());
        }
    }

    public function test_corrupt_task_deadlines_are_not_serialized_as_real_dates(): void
    {
        $validDeadline = now()->addDays(7)->toDateString();
        $task = new Task();
        foreach (['0001-11-30', '0000-00-00', '2025-02-30'] as $corruptDeadline) {
            $task->setRawAttributes(['deadline' => $corruptDeadline], true);
            $this->assertNull($task->normalizedDeadline(), $corruptDeadline);
        }

        $task->setRawAttributes(['deadline' => $validDeadline], true);
        $this->assertSame($validDeadline, $task->normalizedDeadline());
    }
}
