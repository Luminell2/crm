<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Notifications\TaskDueToday;
use App\Notifications\TaskDueTomorrow;
use App\Notifications\TaskOverdue;
use App\Notifications\TaskOverdueForManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sends deadline reminders. Safe to run as often as the scheduler likes:
 * every reminder is claimed with a conditional UPDATE on its marker column,
 * so a task gets each reminder once per deadline/assignee.
 */
class TaskReminderService
{
    /** @return array{day_before: int, due_today: int, overdue: int} */
    public function run(?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(config('app.timezone'));
        $remindersOpen = $now->hour >= config('crm.reminder_hour');

        return [
            'day_before' => $remindersOpen ? $this->dayBefore($now) : 0,
            'due_today' => $this->dueToday($now, $remindersOpen),
            'overdue' => $this->overdue($now),
        ];
    }

    private function dayBefore(CarbonImmutable $now): int
    {
        $tomorrow = $now->addDay();

        return $this->each(
            $this->base()->whereNotNull('assignee_id')
                ->whereBetween('due_at', [$tomorrow->startOfDay(), $tomorrow->endOfDay()]),
            'reminded_day_before_at',
            $now,
            fn (Task $task) => $task->assignee->notify(new TaskDueTomorrow($task)),
        );
    }

    private function dueToday(CarbonImmutable $now, bool $remindersOpen): int
    {
        return $this->each(
            $this->base()->whereNotNull('assignee_id')
                ->whereBetween('due_at', [$now, $now->endOfDay()])
                // Deadlines before the reminder hour still get it, two hours ahead.
                ->when(! $remindersOpen, fn (Builder $q) => $q->where('due_at', '<=', $now->addHours(2))),
            'reminded_due_day_at',
            $now,
            fn (Task $task) => $task->assignee->notify(new TaskDueToday($task)),
        );
    }

    private function overdue(CarbonImmutable $now): int
    {
        return $this->each(
            $this->base()->where('due_at', '<', $now),
            'overdue_notified_at',
            $now,
            function (Task $task) {
                $task->assignee?->notify(new TaskOverdue($task));
                $task->supervisors()->each(fn ($manager) => $manager->notify(new TaskOverdueForManager($task)));
            },
        );
    }

    private function base(): Builder
    {
        return Task::query()
            ->open()
            ->where('status', '!=', TaskStatus::OnReview)
            ->whereNotNull('due_at')
            ->with(['assignee.manager', 'team.lead', 'creator', 'team']);
    }

    private function each(Builder $query, string $marker, CarbonImmutable $now, callable $send): int
    {
        $sent = 0;

        $query->whereNull($marker)->chunkById(200, function ($tasks) use ($marker, $now, $send, &$sent) {
            foreach ($tasks as $task) {
                $claimed = Task::query()->whereKey($task->id)->whereNull($marker)->update([$marker => $now]);

                if ($claimed !== 1) {
                    continue;
                }

                try {
                    $send($task);
                    $sent++;
                } catch (\Throwable $e) {
                    // Release the claim so the next run retries instead of losing the reminder.
                    Task::query()->whereKey($task->id)->update([$marker => null]);
                    report($e);
                }
            }
        });

        return $sent;
    }
}
