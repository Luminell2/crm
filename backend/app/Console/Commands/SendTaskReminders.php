<?php

namespace App\Console\Commands;

use App\Services\TaskReminderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tasks:send-reminders')]
#[Description('Send deadline reminders and overdue notifications for open tasks')]
class SendTaskReminders extends Command
{
    public function handle(TaskReminderService $reminders): int
    {
        $sent = $reminders->run();

        $this->info(sprintf(
            'Reminders sent: day before %d, due today %d, overdue %d.',
            $sent['day_before'], $sent['due_today'], $sent['overdue'],
        ));

        return self::SUCCESS;
    }
}
