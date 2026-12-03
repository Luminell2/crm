<?php

namespace App\Observers;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Notifications\SharedTaskAvailable;
use App\Notifications\TaskAssigned;
use Illuminate\Support\Facades\Auth;

/**
 * Fires assignment notifications and keeps derived fields consistent no matter
 * where the task is changed (API, Filament, tinker).
 */
class TaskObserver
{
    public function creating(Task $task): void
    {
        $this->syncStatusTimestamps($task);
    }

    public function created(Task $task): void
    {
        $this->notifyAssignment($task, assigneeChanged: true);
    }

    public function updating(Task $task): void
    {
        if ($task->isDirty(['due_at', 'assignee_id'])) {
            // New deadline or new person: deadline reminders must be sent again.
            $task->reminded_day_before_at = null;
            $task->reminded_due_day_at = null;
        }

        if ($task->isDirty('due_at')) {
            // Lateness is about the deadline; reassigning a late task must not re-alert managers.
            $task->overdue_notified_at = null;
        }

        if ($task->isDirty('assignee_id') && $task->assignee_id === null) {
            $task->accepted_at = null;
        }

        $this->syncStatusTimestamps($task);
    }

    public function updated(Task $task): void
    {
        if ($task->wasChanged(['assignee_id', 'team_id'])) {
            $this->notifyAssignment($task, assigneeChanged: $task->wasChanged('assignee_id'));
        }
    }

    private function syncStatusTimestamps(Task $task): void
    {
        if (! $task->isDirty('status') && $task->exists) {
            return;
        }

        $task->completed_at = $task->status === TaskStatus::Done ? ($task->completed_at ?? now()) : null;

        if ($task->status === TaskStatus::InProgress && $task->assignee_id && ! $task->accepted_at) {
            $task->accepted_at = now();
        }
    }

    private function notifyAssignment(Task $task, bool $assigneeChanged): void
    {
        $actorId = Auth::id();

        if ($task->assignee_id) {
            // Taking a shared task yourself is not news to you.
            if ($assigneeChanged && $task->assignee_id !== $actorId && $task->assignee?->is_active) {
                $task->assignee->notify(new TaskAssigned($task));
            }

            return;
        }

        if ($task->team_id) {
            $task->team->members()
                ->where('users.is_active', true)
                ->when($actorId, fn ($q) => $q->where('users.id', '!=', $actorId))
                ->get()
                ->each(fn (User $member) => $member->notify(new SharedTaskAvailable($task)));
        }
    }
}
