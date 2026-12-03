<?php

namespace App\Notifications;

class TaskOverdueForManager extends TaskNotification
{
    public function type(): string
    {
        return 'task_overdue_manager';
    }

    public function subject(): string
    {
        return 'Сотрудник не выполнил задачу в срок';
    }

    public function message(): string
    {
        $who = $this->task->assignee?->name ?? 'никто не взял её в работу';

        return 'Задача «'.$this->task->title.'» просрочена (ответственный: '.$who.').';
    }
}
