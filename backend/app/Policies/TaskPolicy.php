<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;

class TaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    /** Same rule as Task::scopeVisibleTo so lists and direct access never disagree. */
    public function view(User $user, Task $task): bool
    {
        return $user->is_active && Task::query()->visibleTo($user)->whereKey($task->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->canManageTasks();
    }

    /**
     * Full team mode: any active user can edit and move tasks across the board.
     */
    public function update(User $user, Task $task): bool
    {
        return $this->create($user);
    }

    /**
     * Only admins and the task's creator may delete or restore a task.
     */
    public function delete(User $user, Task $task): bool
    {
        return $user->is_active && ($user->isAdmin() || $task->creator_id === $user->id);
    }

    public function restore(User $user, Task $task): bool
    {
        return $this->delete($user, $task);
    }

    public function forceDelete(User $user, Task $task): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    // Filament bulk actions check the *Any abilities; records are re-checked
    // individually via authorizeIndividualRecords() in TasksTable.
    public function deleteAny(User $user): bool
    {
        return $this->create($user);
    }

    public function restoreAny(User $user): bool
    {
        return $this->create($user);
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    public function accept(User $user, Task $task): bool
    {
        return $this->view($user, $task)
            && ! $task->status->isClosed()
            && ($task->isShared() || $task->assignee_id === $user->id);
    }

    public function changeStatus(User $user, Task $task): bool
    {
        return ($user->is_active && $task->assignee_id === $user->id) || $this->update($user, $task);
    }

    public function comment(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }

    public function attach(User $user, Task $task): bool
    {
        return ($user->is_active && $task->assignee_id === $user->id) || $this->update($user, $task);
    }

    public function deleteAttachment(User $user, Task $task, TaskAttachment $attachment): bool
    {
        return ($user->is_active && $attachment->user_id === $user->id && $this->view($user, $task))
            || $this->delete($user, $task);
    }
}
