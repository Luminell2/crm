<?php

namespace App\Notifications;

class TaskStatusChanged extends TaskNotification
{
    public function type(): string
    {
        return 'task_status_changed';
    }

    public function subject(): string
    {
        return 'Статус задачи изменён';
    }

    public function message(): string
    {
        return 'Задача «'.$this->task->title.'» переведена в статус «'.$this->task->status->getLabel().'».';
    }

    protected function sendsMail(): bool
    {
        return false;
    }
}
