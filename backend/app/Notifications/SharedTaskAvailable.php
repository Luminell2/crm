<?php

namespace App\Notifications;

class SharedTaskAvailable extends TaskNotification
{
    public function type(): string
    {
        return 'shared_task_available';
    }

    public function subject(): string
    {
        return 'Общая задача команды';
    }

    public function message(): string
    {
        return 'Для команды «'.$this->task->team?->name.'» появилась задача «'.$this->task->title.'». Её можно взять в работу.';
    }
}
