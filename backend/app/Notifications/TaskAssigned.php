<?php

namespace App\Notifications;

class TaskAssigned extends TaskNotification
{
    public function type(): string
    {
        return 'task_assigned';
    }

    public function subject(): string
    {
        return 'Новая задача';
    }

    public function message(): string
    {
        return 'Вам назначена задача «'.$this->task->title.'».';
    }
}
