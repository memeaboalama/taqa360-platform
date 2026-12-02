<?php

namespace App\Domain\Project\Notifications;

use Domain\Educator\Models\Educator;
use Domain\Project\Models\Task;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TaskCompletionSubmittedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private Task $task,
        private Educator $educator,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'task_completion_submitted',
            'task_id' => $this->task->uuid,
            'task_title' => $this->task->title,
            'educator_name' => $this->educator->name,
            'message' => 'A specialist submitted this task for completion review.',
        ];
    }
}
