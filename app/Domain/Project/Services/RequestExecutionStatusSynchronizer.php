<?php

namespace Domain\Project\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RequestExecutionStatusSynchronizer
{
    public function syncForProject(int $projectId): void
    {
        $project = DB::table('projects')
            ->where('id', $projectId)
            ->first(['educational_request_id']);

        if (!$project?->educational_request_id) {
            return;
        }

        $request = DB::table('educational_requests')
            ->where('id', $project->educational_request_id)
            ->first(['status', 'execution_status']);

        if (!$request || \in_array($request->status, ['rejected', 'cancelled'], true)) {
            return;
        }

        $tasks = DB::table('tasks')
            ->where('project_id', $projectId)
            ->get(['id', 'status']);

        $taskStatuses = $tasks->map(fn (object $task): string => strtoupper(str_replace('-', '_', (string) $task->status)));
        $allTasksCompleted = $tasks->isNotEmpty()
            && $taskStatuses->every(fn (string $status): bool => $status === 'COMPLETED');
        $workStarted = $taskStatuses->contains(fn (string $status): bool => \in_array($status, ['IN_PROGRESS', 'COMPLETED'], true));
        $assigned = $tasks->isNotEmpty() && DB::table('assignments')
            ->whereIn('task_id', $tasks->pluck('id'))
            ->whereNull('deleted_at')
            ->whereIn('status', ['accepted', 'in_progress', 'completed', 'ACCEPTED', 'IN_PROGRESS', 'COMPLETED'])
            ->exists();

        $currentStatus = str_replace('_', '-', strtolower((string) $request->execution_status));
        $targetStatus = match (true) {
            $allTasksCompleted => 'completed',
            $workStarted => 'in-progress',
            $assigned => 'assigned',
            \in_array($currentStatus, ['completed', 'in-progress', 'assigned'], true) => 'approved',
            default => null,
        };

        if ($targetStatus === null || $targetStatus === $currentStatus) {
            return;
        }

        DB::transaction(function () use ($project, $request, $targetStatus): void {
            DB::table('educational_requests')
                ->where('id', $project->educational_request_id)
                ->update([
                    'execution_status' => $targetStatus,
                    'updated_at' => now(),
                ]);

            if (Schema::hasTable('request_activity_logs')) {
                DB::table('request_activity_logs')->insert([
                    'educational_request_id' => $project->educational_request_id,
                    'activity_type' => 'fulfillment',
                    'from_status' => $request->execution_status,
                    'to_status' => $targetStatus,
                    'reason' => 'تمت مزامنة حالة التنفيذ مع حالات مهام المشروع.',
                    'actor_name' => 'النظام',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }
}
