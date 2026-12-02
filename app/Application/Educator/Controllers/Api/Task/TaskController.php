<?php

namespace App\Application\Educator\Controllers\Api\Task;

use App\Actions\Project\Task\CreateSubTaskAction;
use App\Actions\Project\Task\UpdateSubTaskAction;
use App\Application\Project\Enums\AssignmentStatus;
use App\Application\Project\Enums\ProjectStatus;
use App\Application\Project\Requests\Task\StoreTaskNoteRequest;
use App\Application\Project\Requests\Task\UploadAttachmentRequest;
use App\Domain\Educator\Resource\Task\TaskDetailResource;
use App\Domain\Educator\Resource\Task\TaskFileResource;
use App\Domain\Educator\Resource\Task\TaskResource;
use App\Domain\Project\Actions\Task\CreateTaskNoteAction;
use Domain\Project\Actions\Project\LogProjectActivityAction;
use Domain\Admin\Models\Admin;
use App\Domain\Project\Notifications\TaskCompletionSubmittedNotification;
use App\Http\Controllers\Controller;

use App\Http\Requests\Api\V1\Educator\Project\Task\UpdateSubTaskRequest;

use App\Support\Traits\Api\ApiResponseTraitV2;
use Domain\Project\Actions\Task\StoreAttachmentAction;
use Domain\Project\Models\SubTask;
use Domain\Project\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TaskController extends Controller
{
    use ApiResponseTraitV2;

    protected function assertEducatorOwnsTask(Request $request, Task $task): bool
    {
        return $task->assignments()->where('assigned_to', $request->user()->id)->where('status', 'accepted')->exists();
    }

    protected function assertEducatorCanViewTask(Request $request, Task $task): bool
    {
        // a cancelled assignment withdraws the relationship, so the task must not
        // be viewable by that specialist any more
        return $task->assignments()
            ->where('assigned_to', $request->user()->id)
            ->where('status', '!=', \App\Application\Project\Enums\AssignmentStatus::CANCELLED)
            ->exists();
    }

    public function fetch(Request $request): JsonResponse
    {
        $educatorId = auth()->id();
        $tasks = Task::whereHas('assignments', function ($query) use ($educatorId) {
                $query->where('assigned_to', $educatorId)
                    ->where('status', AssignmentStatus::ACCEPTED);
            })
            ->with(['assignments' => function ($query) use ($educatorId) {
                $query->where('assigned_to', $educatorId)
                    ->whereIn('status', [
                        AssignmentStatus::ACCEPTED,
                        AssignmentStatus::COMPLETED,
                        AssignmentStatus::REJECTED,
                        AssignmentStatus::REJECTED_BY_EDUCATOR,
                        AssignmentStatus::CANCELLED
                    ]);
            }])
            ->orderBy('created_at', 'desc')
            ->get();

        return $this->responseData([
            'tasks' => TaskResource::collection($tasks->load(['project']))
        ], 200, 'Tasks retrieved successfully');
    }

    public function show(Request $request, Task $task): JsonResponse
    {
        if (!$this->assertEducatorCanViewTask($request, $task))
            return $this->responseError([], 403, 'You are not authorized to view this task.');

        return $this->responseData([
            'task' => TaskDetailResource::make($task->load(['project','subTasks', 'notes.creatable', 'attachments', 'assignments', 'activityLog']))]
            , 200, 'Task details retrieved successfully'
        );
    }

    public function complete(Request $request, Task $task, LogProjectActivityAction $logActivity): JsonResponse
    {
        if (! $this->assertEducatorOwnsTask($request, $task)) {
            return $this->responseError([], 403, 'Unauthorized');
        }

        if ($task->status !== ProjectStatus::IN_PROGRESS) {
            return $this->responseError([], 409, 'Task must be in progress before it can be completed.');
        }

        if (($task->completion_review_status ?? 'not_requested') === 'pending') {
            return $this->responseError([], 409, 'Completion is already waiting for supervisor review.');
        }

        $task->update([
            'completion_review_status' => 'pending',
            'completion_requested_at' => now(),
            'completion_reviewed_at' => null,
            'completion_reviewed_by' => null,
            'completion_rejection_reason' => null,
        ]);

        $logActivity->forTask($task, LogProjectActivityAction::TASK_COMPLETION_SUBMITTED, [
            'title' => $task->title,
            'educator' => $request->user()->name,
        ]);
        Admin::query()->each(fn (Admin $admin) => $admin->notify(new TaskCompletionSubmittedNotification($task, $request->user())));

        return $this->responseData(['task' => $task->fresh(['assignments','subTasks','attachments','notes'])], 200, 'Completion submitted for supervisor review.');
    }

    public function start(Request $request, Task $task): JsonResponse
    {
        if (! $this->assertEducatorOwnsTask($request, $task)) {
            return $this->responseError([], 403, 'Unauthorized');
        }

        return $this->responseError([], 403, 'Only the supervisor can start a task.');
    }

    public function uploadAttachment(UploadAttachmentRequest $request, Task $task, StoreAttachmentAction $storeAttachmentAction): JsonResponse
    {
        try {
            if (!$this->assertEducatorOwnsTask($request, $task))
                return $this->responseError([], 403, 'You are not authorized to view this task.');

            $task = $storeAttachmentAction->handle($request, $task, "TASK_DELIVERABLES", null, auth()->user());

            $deliverable = $task->attachments()->where('collection_name', 'task_deliverables')->orderByDesc('id')->first();

            return $this->responseData(
                data: ['deliverable' => new TaskFileResource($deliverable)],
                msg: "Deliverable uploaded successfully"
            );

        } catch (\Exception $e) {
            return $this->responseError(data: ['error' => $e->getMessage()], msg: "File upload failed.", code: 400);
        }
    }

    public function destroyDeliverable(Task $task, string $deliverableId): JsonResponse
    {
        $educatorId = auth()->id();
        $isAssigned = $task->assignments()->where('assigned_to', $educatorId)->where('status', AssignmentStatus::ACCEPTED)->exists();

        if (!$isAssigned) {
            return $this->responseError([], 403, 'You are not authorized to delete deliverables from this task.');
        }

        $file = $task->attachments()->where('uuid', $deliverableId)->where('collection_name', 'task_deliverables')->firstOrFail();

        Storage::disk($file->storage)->delete($file->path);
        $file->delete();

        return $this->responseData([], 200, 'Deliverable deleted successfully');
    }

    public function storeTaskNote(
        StoreTaskNoteRequest $request,
        Task $task,
        CreateTaskNoteAction $createTaskNoteAction
    ): JsonResponse {
        if (! $this->assertEducatorOwnsTask($request, $task)) {
            return $this->responseError([], 403, 'You are not authorized to add notes to this task.');
        }

        $note = $createTaskNoteAction->execute($task, $request->validated(), (string) $request->user()->id);

        return $this->responseData([
            'note' => \Domain\Project\Resources\Task\TaskNoteResource::make($note->load('creatable')),
        ], 201, 'Note added successfully');
    }
}
