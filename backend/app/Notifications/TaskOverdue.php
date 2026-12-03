<?php

namespace App\Notifications;

class TaskOverdue extends TaskNotification
{
    public function type(): string
    {
        return 'task_overdue';
    }

    public function subject(): string
    {
        return 'Задача просрочена';
    }

    public function message(): string
    {
        return 'Срок задачи «'.$this->task->title.'» истёк, а она не выполнена.';
    }
}
