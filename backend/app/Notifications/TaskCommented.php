<?php

namespace App\Notifications;

use App\Models\Task;
use App\Models\TaskComment;

class TaskCommented extends TaskNotification
{
    public function __construct(Task $task, public TaskComment $comment)
    {
        parent::__construct($task);
    }

    public function type(): string
    {
        return 'task_commented';
    }

    public function subject(): string
    {
        return 'Новый комментарий';
    }

    public function message(): string
    {
        return $this->comment->user->name.' прокомментировал(а) задачу «'.$this->task->title.'»: '.str($this->comment->body)->limit(120);
    }

    protected function sendsMail(): bool
    {
        return false;
    }
}
