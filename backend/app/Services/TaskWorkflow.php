<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Notifications\TaskCommented;
use App\Notifications\TaskStatusChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Employee-side actions on a task. Authorization is done by TaskPolicy before
 * these are called; the methods here enforce state rules.
 */
class TaskWorkflow
{
    public function accept(Task $task, User $user): Task
    {
        return DB::transaction(function () use ($task, $user) {
            /** @var Task $locked */
            $locked = Task::query()->lockForUpdate()->findOrFail($task->id);

            if ($locked->assignee_id !== null && $locked->assignee_id !== $user->id) {
                throw ValidationException::withMessages(['task' => 'Задачу уже взял другой сотрудник.']);
            }

            if ($locked->status->isClosed()) {
                throw ValidationException::withMessages(['task' => 'Задача уже закрыта.']);
            }

            $locked->assignee_id = $user->id;
            // Accepting again must not pull a task back from review.
            if ($locked->status === TaskStatus::New || $locked->status === TaskStatus::Backlog) {
                $locked->status = TaskStatus::InProgress;
            }
            $locked->accepted_at ??= now();
            $locked->save();

            $this->notifyCreatorAboutStatus($locked, $user);

            return $locked;
        });
    }

    public function changeStatus(Task $task, User $user, TaskStatus $status): Task
    {
        // Someone who merely executes the task (even a manager) works within the assignee statuses.
        if (! $user->can('update', $task)) {
            if (! in_array($status, TaskStatus::forAssignee(), true)) {
                throw ValidationException::withMessages(['status' => 'Этот статус может поставить только руководитель.']);
            }
            if ($task->status === TaskStatus::Cancelled) {
                throw ValidationException::withMessages(['status' => 'Задача отменена руководителем.']);
            }
        }

        if ($task->status === $status) {
            return $task;
        }

        $task->status = $status;
        $task->save();

        $this->notifyCreatorAboutStatus($task, $user);

        return $task;
    }

    public function comment(Task $task, User $user, string $body): TaskComment
    {
        $comment = $task->comments()->create(['user_id' => $user->id, 'body' => $body]);
        $comment->setRelation('user', $user);

        collect([$task->creator, $task->assignee])
            ->filter()
            ->unique('id')
            ->reject(fn (User $u) => $u->id === $user->id)
            ->each(fn (User $u) => $u->notify(new TaskCommented($task, $comment)));

        return $comment;
    }

    private function notifyCreatorAboutStatus(Task $task, User $actor): void
    {
        $creator = $task->creator;

        if ($creator && $creator->id !== $actor->id) {
            $creator->notify(new TaskStatusChanged($task));
        }
    }
}
