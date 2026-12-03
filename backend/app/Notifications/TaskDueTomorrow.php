<?php

namespace App\Notifications;

class TaskDueTomorrow extends TaskNotification
{
    public function type(): string
    {
        return 'task_due_tomorrow';
    }

    public function subject(): string
    {
        return 'Дедлайн завтра';
    }

    public function message(): string
    {
        return 'Завтра истекает срок задачи «'.$this->task->title.'».';
    }
}
