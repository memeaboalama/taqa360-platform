<?php

namespace Application\Project\Controllers\Api;

use App\Application\Project\Enums\AssignmentStatus;
use App\Application\Project\Enums\ProjectStatus;
use App\Application\Project\Requests\Project\ChangeProjectStatusRequest;
use App\Application\Project\Requests\Task\AssignmentRequest;
use App\Application\Project\Requests\Task\StoreTaskNoteRequest;
use App\Application\Project\Requests\Task\StoreTaskRequest;
use App\Application\Project\Requests\Task\UpdateTaskRequest;
use App\Application\Project\Requests\Task\UploadAttachmentRequest;
use App\Domain\Project\Actions\Task\Assignmts\AssignTaskToEducatorAction;
use App\Domain\Project\Actions\Task\Assignmts\CancelAssignmentAction;
use App\Domain\Project\Actions\Task\Bidding\CloseBaddingTaskAction;
use App\Domain\Project\Actions\Task\Bidding\OpenBaddingTaskAction;
use App\Domain\Project\Actions\Task\CreateTaskNoteAction;
use Domain\Project\Actions\Project\LogProjectActivityAction;
use App\Domain\Project\Actions\Task\UpdateTaskNoteAction;
use Domain\Project\Resources\Task\TaskNoteResource;
use App\Http\Controllers\Controller;
use App\Support\Traits\Api\ApiResponseTrait;

use Domain\Project\Actions\Task\CreateTaskAction;
use Domain\Project\Actions\Task\TaskChangeStatusAction;
use Domain\Educator\Models\Educator;
use Domain\Project\Actions\Task\DeleteTaskAction;
use Domain\Project\Actions\Task\StoreAttachmentAction;
use Domain\Project\Actions\Task\SubTask\FetchSubTaskAction;
use Domain\Project\Actions\Task\UpdateTaskAction;
use Domain\Project\Models\Assignment;
use Domain\Project\Models\Task;
use Domain\Project\Models\TaskNote;
use Domain\Project\Services\RequestExecutionStatusSynchronizer;
use Domain\Project\Resources\Task\AssignmentResource;
use Domain\Project\Resources\Task\SubTaskResource;
use Domain\Project\Resources\Task\TaskDetailResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    use ApiResponseTrait;

    public function store(
        StoreTaskRequest $request,
        CreateTaskAction $createTaskAction,
        LogProjectActivityAction $logActivity,
        RequestExecutionStatusSynchronizer $requestStatusSynchronizer
    ): JsonResponse
    {
        $taskData = $request->validated();
        $task = $createTaskAction->handle($taskData);

        $logActivity->forTask($task, LogProjectActivityAction::TASK_CREATED, [
            'title' => $task->title,
        ]);
        $requestStatusSynchronizer->syncForProject((int) $task->project_id);

        return $this->responseData(data: [
            'task' => new TaskDetailResource($task->load(['assignments.educator']))
        ]);
    }

    public function show(Task $task): JsonResponse
    {
        return $this->responseData(data: [
            'task' => new TaskDetailResource($task->load(['assignments.educator', 'subTasks', 'attachments', 'notes.creatable', 'activityLog']))
        ]);
    }

    public function update(UpdateTaskRequest $request, Task $task, UpdateTaskAction $updateTaskAction, LogProjectActivityAction $logActivity): JsonResponse
    {
        try {
            $updatedTask = $updateTaskAction->handle($task->id, $request->validated());
            $logActivity->forTask($task, LogProjectActivityAction::TASK_UPDATED, [
                'title' => $updatedTask->title,
            ]);
            return $this->responseData(data: ['task' => new TaskDetailResource($updatedTask)],msg:"Task Updated successfully" , code: 200);
        } catch (\Exception $e) {
            return $this->responseError(data: ['error' => $e->getMessage()], msg: "Failed to update task", code: 500);
        }
    }

    public function destroy(
        Task $task,
        DeleteTaskAction $deleteTaskAction,
        LogProjectActivityAction $logActivity,
        RequestExecutionStatusSynchronizer $requestStatusSynchronizer
    ): JsonResponse
    {
        try {
            // log before deleting: the row cascades away with the task
            $logActivity->forTask($task, LogProjectActivityAction::TASK_DELETED, [
                'title' => $task->title,
            ]);
            $projectId = (int) $task->project_id;
            $deleteTaskAction->handle($task);
            $requestStatusSynchronizer->syncForProject($projectId);
            return $this->responseData(data: [],msg:"Task Deleted successfully" , code: 200);
        } catch (\Exception $e) {
            return $this->responseError(data: ['error' => $e->getMessage()], msg: "Failed to delete task", code: 500);
        }
    }


    public function changeStatus(
        ChangeProjectStatusRequest $request,
        Task $task,
        TaskChangeStatusAction $taskChangeStatusAction,
        LogProjectActivityAction $logActivity,
        RequestExecutionStatusSynchronizer $requestStatusSynchronizer
    ): JsonResponse
    {
        try {
            $requestedStatus = $request->validated()['status'] ?? null;
            if ($requestedStatus === \App\Application\Project\Enums\ProjectStatus::COMPLETED->value
                && ($task->completion_review_status ?? 'not_requested') !== 'pending') {
                return $this->responseError(msg: 'The specialist must submit the task for review before it can be completed.', code: 409);
            }

            $previous = $task->status instanceof \BackedEnum ? $task->status->value : $task->status;
            $updatedTask = $taskChangeStatusAction->handle($task, $request->validated());
            $project = $task->project;
            if ($project && $requestedStatus === ProjectStatus::IN_PROGRESS->value && $project->status === ProjectStatus::PENDING) {
                $project->update(['status' => ProjectStatus::IN_PROGRESS]);
                $logActivity->forProject($project, LogProjectActivityAction::PROJECT_STATUS_CHANGED, [
                    'from' => ProjectStatus::PENDING->value,
                    'to' => ProjectStatus::IN_PROGRESS->value,
                    'reason' => 'A project task was started by the supervisor.',
                ]);
            }
            if ($requestedStatus === \App\Application\Project\Enums\ProjectStatus::COMPLETED->value) {
                $task->update([
                    'completion_review_status' => 'approved',
                    'completion_reviewed_at' => now(),
                    'completion_reviewed_by' => auth('admin-api')->id(),
                    'completion_rejection_reason' => null,
                ]);
                $updatedTask->refresh();
                $task->assignments()
                    ->whereIn('status', [AssignmentStatus::ACCEPTED->value, AssignmentStatus::IN_PROGRESS->value])
                    ->update(['status' => AssignmentStatus::COMPLETED->value, 'completed_at' => now()]);
                $logActivity->forTask($task, LogProjectActivityAction::TASK_COMPLETION_REVIEWED, [
                    'decision' => 'approved',
                    'title' => $task->title,
                ]);

                if ($project
                    && $project->status !== ProjectStatus::CANCELED
                    && $project->tasks()->exists()
                    && ! $project->tasks()->where('status', '!=', ProjectStatus::COMPLETED->value)->exists()) {
                    $previousProjectStatus = $project->status;
                    if ($previousProjectStatus !== ProjectStatus::COMPLETED) {
                        $project->update(['status' => ProjectStatus::COMPLETED]);
                        $logActivity->forProject($project, LogProjectActivityAction::PROJECT_STATUS_CHANGED, [
                            'from' => $previousProjectStatus instanceof \BackedEnum ? $previousProjectStatus->value : (string) $previousProjectStatus,
                            'to' => ProjectStatus::COMPLETED->value,
                            'reason' => 'All project tasks were approved as completed.',
                        ]);
                    }
                }
            }
            $logActivity->forTask($task, LogProjectActivityAction::TASK_STATUS_CHANGED, [
                'from' => (string) $previous,
                'to' => (string) ($updatedTask->status instanceof \BackedEnum ? $updatedTask->status->value : $updatedTask->status),
                'title' => $task->title,
                'reason' => $request->input('reason'),
            ]);
            $requestStatusSynchronizer->syncForProject((int) $task->project_id);

            return $this->responseData(data: [
                'task' => new TaskDetailResource($updatedTask->load(['assignments.educator']))
            ]);
        } catch (\Exception $e) {
            return $this->responseError(msg: $e->getMessage(), code: 400);
        }
    }

    public function rejectCompletion(Request $request, Task $task, LogProjectActivityAction $logActivity): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        if ($task->status !== \App\Application\Project\Enums\ProjectStatus::IN_PROGRESS
            || ($task->completion_review_status ?? 'not_requested') !== 'pending') {
            return $this->responseError(msg: 'There is no completion request waiting for review.', code: 409);
        }

        $task->update([
            'completion_review_status' => 'rejected',
            'completion_reviewed_at' => now(),
            'completion_reviewed_by' => auth('admin-api')->id(),
            'completion_rejection_reason' => $data['reason'],
        ]);

        $logActivity->forTask($task, LogProjectActivityAction::TASK_COMPLETION_REVIEWED, [
            'decision' => 'rejected',
            'reason' => $data['reason'],
            'title' => $task->title,
        ]);

        return $this->responseData(data: ['task' => new TaskDetailResource($task->load(['assignments.educator']))], msg: 'Completion rejected and returned to the specialist.');
    }

    public function openBidding(Request $request, Task $task, OpenBaddingTaskAction $openBaddingTaskAction, LogProjectActivityAction $logActivity): JsonResponse
    {
        try {
            $openBaddingTaskAction->handle($task);
            $logActivity->forTask($task, LogProjectActivityAction::TASK_BIDDING_OPENED, [
                'title' => $task->title,
            ]);
            return $this->responseData(data: ['task' => new TaskDetailResource($task)]);
        } catch (\Exception $e) {
            return $this->responseError(msg: $e->getMessage(), code: 400);
        }
    }

    public function closeBidding(Request $request, Task $task, CloseBaddingTaskAction $openBaddingTaskAction, LogProjectActivityAction $logActivity): JsonResponse
    {
        try {
            $openBaddingTaskAction->handle($task);
            $logActivity->forTask($task, LogProjectActivityAction::TASK_BIDDING_CLOSED, [
                'title' => $task->title,
            ]);
            return $this->responseData(data: ['task' => new TaskDetailResource($task)]);
        } catch (\Exception $e) {
            return $this->responseError(msg: $e->getMessage(), code: 400);
        }
    }

    public function assignEducators(AssignmentRequest $request, Task $task, AssignTaskToEducatorAction $assignTaskToEducatorAction, LogProjectActivityAction $logActivity)
    {
        $assignmentData = $request->validated();

        $logActivity->trace('TaskController@assignEducators', [
            'task_id' => $task->id,
            'educators_requested' => $assignmentData['educators'] ?? [],
        ]);

        try {
            foreach ($assignmentData['educators'] as $educatorUuid) {
                $educator = Educator::where('uuid', $educatorUuid)->first();

                if (! $educator) {
                    throw new \Exception('Educator not found.');
                }

                $assignTaskToEducatorAction->handle($task, $educator, $assignmentData);
                $logActivity->forTask($task, LogProjectActivityAction::EDUCATOR_ASSIGNED, [
                    'educator' => $educator->name,
                    'title' => $task->title,
                ]);
            }

            return $this->responseData(data: [
                'task' => new TaskDetailResource($task->load(['assignments.educator'])),
            ]);
        } catch (\Exception $e) {
            $logActivity->trace('assignEducators FAILED', ['task_id' => $task->id], $e);
            return $this->responseError(msg: $e->getMessage(), code: 400);
        }
    }

    public function cancelAssignment(Request $request, Assignment $assignment, CancelAssignmentAction $cancelAssignmentAction, LogProjectActivityAction $logActivity)
    {
        try {
            // the reason is optional, so it arrives as null when the admin leaves
            // the field empty; reading it straight off the request used to pass
            // null into a string-typed parameter and 500 the whole request
            $reason = $request->input('reason') ?? '';
            $task = $assignment->task;
            $educatorName = $assignment->educator?->name;
            $assignment = $cancelAssignmentAction->handle($reason, $assignment->id);
            $logActivity->forTask($task, LogProjectActivityAction::ASSIGNMENT_CANCELLED, [
                'educator' => $educatorName,
                'title' => $task->title,
                'reason' => $reason ?: null,
            ]);

            return $this->responseData(data: [
                'assignment' => new AssignmentResource($assignment->load('educator')),
            ]);
        } catch (\Exception $e) {
            return $this->responseError(msg: $e->getMessage(), code: 400);
        }
    }


    public function fetchSubTask(Task $task, FetchSubTaskAction $fetchSubTaskAction): JsonResponse
    {
        $subTasks = $fetchSubTaskAction->handle($task);

        return $this->responseData(data: [
            'subTasks' => SubTaskResource::collection($subTasks),
        ]);
    }

    public function uploadAttachment(UploadAttachmentRequest $request, Task $task, StoreAttachmentAction $storeAttachmentAction, LogProjectActivityAction $logActivity): JsonResponse
    {
        try {
            $userId = auth()->id();

            if(get_class(auth()->user()) != 'Domain\Admin\Models\Admin') {

                $isAssigned = $task->assignments()->where('assigned_to', $userId)->where('status', AssignmentStatus::ACCEPTED)->exists();

                if (!$isAssigned) {
                    return $this->responseError([], 403, 'You are not authorized to add notes to this task.');
                }
            }

            $task = $storeAttachmentAction->handle($request, $task, "TASK_ATTACHMENT", null, auth()->user());
            $logActivity->forTask($task, LogProjectActivityAction::TASK_ATTACHMENT_ADDED, [
                'title' => $task->title,
                'file' => $request->input('name') ?? ($request->file('file')?->getClientOriginalName()),
            ]);
            return $this->responseData(
                data: ['task' => new SubTaskResource($task)],
                msg: "Attachment uploaded successfully"
            );

        } catch (\Exception $e) {
            return $this->responseError(msg: $e->getMessage(), code: 400);
        }
    }

    public function storeTaskNote(StoreTaskNoteRequest $request, Task $task, CreateTaskNoteAction $action, LogProjectActivityAction $logActivity): JsonResponse
    {
        $userId = auth()->id();

        if(get_class(auth()->user()) !== 'Domain\Admin\Models\Admin') {

            $isAssigned = $task->assignments()->where('assigned_to', $userId)->where('status', AssignmentStatus::ACCEPTED)->exists();

            if (!$isAssigned) {
                return $this->responseError([], 403, 'You are not authorized to add notes to this task.');
            }
        }

        $note = $action->execute($task, $request->validated(), $userId);

        $logActivity->forTask($task, LogProjectActivityAction::TASK_NOTE_ADDED, [
            'title' => $task->title,
        ]);

        return $this->responseData([
            'note' => TaskNoteResource::make($note)
        ], 201, 'Note added successfully');
    }

    public function updateTaskNote(StoreTaskNoteRequest $request, TaskNote $taskNote, UpdateTaskNoteAction $action): JsonResponse
    {
        $userId = auth()->id();

        if(get_class(auth()->user()) != 'Domain\Admin\Models\Admin') {

            $isAssigned = $taskNote->assignments()->where('assigned_to', $userId)->where('status', AssignmentStatus::ACCEPTED)->exists();

            if (!$isAssigned) {
                return $this->responseError([], 403, 'You are not authorized to add notes to this task.');
            }
        }

        $note = $action->execute($taskNote, $request->validated());

        return $this->responseData([
            'note' => TaskNoteResource::make($note)
        ], 201, 'Note Updated successfully');
    }

    // public function storeDeliverable(StoreTaskDeliverableRequest $request, Task $task): JsonResponse
    // {
    //     $educatorId = auth()->id();
    //     $isAssigned = $task->assignments()->where('assigned_to', $educatorId)->where('status', AssignmentStatus::ACCEPTED)->exists();

    //     if (!$isAssigned) {
    //         return $this->responseError([], 403, 'You are not authorized to add deliverables to this task.');
    //     }

    //     if ($request->hasFile('file') && $request->file('file')->isValid()) {
    //         $file = $request->file('file');
    //         $fileName = Str::uuid() . '.' . $file->getClientOriginalExtension();
    //         $path = $file->storeAs('task_deliverables/' . $task->id, $fileName, 'public');

    //         $taskFile = $task->files()->create([
    //             'title' => $request->input('title', $file->getClientOriginalName()),
    //             'file_name' => $fileName,
    //             'original_name' => $file->getClientOriginalName(),
    //             'mime_type' => $file->getMimeType(),
    //             'collection_name' => 'task_deliverables',
    //             'type' => 'deliverable',
    //             'storage' => 'public',
    //             'path' => $path,
    //             'size' => $file->getSize(),
    //             'uploader_type' => get_class(auth()->user()),
    //             'uploader_id' => auth()->id(),
    //         ]);

    //         return $this->responseData([
    //             'deliverable' => TaskFileResource::make($taskFile)
    //         ], 201, 'Deliverable uploaded successfully');
    //     }

    //     return $this->responseError([], 400, 'File upload failed.');
    // }

    // public function destroyDeliverable(Task $task, string $deliverableId): JsonResponse
    // {
    //     $educatorId = auth()->id();
    //     $isAssigned = $task->assignments()->where('assigned_to', $educatorId)->where('status', AssignmentStatus::ACCEPTED)->exists();

    //     if (!$isAssigned) {
    //         return $this->responseError([], 403, 'You are not authorized to delete deliverables from this task.');
    //     }

    //     $file = $task->files()->where('uuid', $deliverableId)->where('collection_name', 'task_deliverables')->firstOrFail();

    //     Storage::disk($file->storage)->delete($file->path);
    //     $file->delete();

    //     return $this->responseData([], 200, 'Deliverable deleted successfully');
    // }
}
