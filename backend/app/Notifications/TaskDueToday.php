<?php

namespace App\Notifications;

class TaskDueToday extends TaskNotification
{
    public function type(): string
    {
        return 'task_due_today';
    }

    public function subject(): string
    {
        return 'Дедлайн сегодня';
    }

    public function message(): string
    {
        return 'Сегодня истекает срок задачи «'.$this->task->title.'».';
    }
}
