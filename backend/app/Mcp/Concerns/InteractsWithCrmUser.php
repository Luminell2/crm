<?php

namespace App\Mcp\Concerns;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Laravel\Mcp\Request;

trait InteractsWithCrmUser
{
    protected function resolveUser(Request $request): ?User
    {
        $user = $request->user();

        if ($user instanceof User) {
            return $user->is_active ? $user : null;
        }

        if (app()->runningInConsole()) {
            $email = config('crm.mcp_user_email');
            if (is_string($email) && $email !== '') {
                return User::query()
                    ->where('email', $email)
                    ->where('is_active', true)
                    ->first();
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatTask(Task $task, User $user, bool $withDetails = false): array
    {
        $data = [
            'id' => $task->id,
            'title' => $task->title,
            'description' => $task->description,
            'priority' => $task->priority->value,
            'priority_label' => $task->priority->getLabel(),
            'status' => $task->status->value,
            'status_label' => $task->status->getLabel(),
            'due_at' => $task->due_at?->toIso8601String(),
            'relevant_until' => $task->relevant_until?->toDateString(),
            'is_backlog' => $task->isBacklog(),
            'is_overdue' => $task->isOverdue(),
            'is_relevance_expired' => $task->isRelevanceExpired(),
            'is_shared' => $task->isShared(),
            'accepted_at' => $task->accepted_at?->toIso8601String(),
            'completed_at' => $task->completed_at?->toIso8601String(),
            'created_at' => $task->created_at?->toIso8601String(),
            'creator' => $task->creator ? ['id' => $task->creator->id, 'name' => $task->creator->name] : null,
            'assignee' => $task->assignee ? ['id' => $task->assignee->id, 'name' => $task->assignee->name] : null,
            'team' => $task->team ? ['id' => $task->team->id, 'name' => $task->team->name] : null,
        ];

        if ($task->attachments_count !== null) {
            $data['attachments_count'] = $task->attachments_count;
        }

        if ($task->comments_count !== null) {
            $data['comments_count'] = $task->comments_count;
        }

        if ($withDetails) {
            $data['attachments'] = $task->attachments->map(fn ($attachment) => [
                'id' => $attachment->id,
                'kind' => $attachment->kind->value,
                'original_name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size' => $attachment->size,
                'uploaded_by' => $attachment->user?->name,
                'created_at' => $attachment->created_at?->toIso8601String(),
            ])->values()->all();

            $data['comments'] = $task->comments->map(fn ($comment) => [
                'id' => $comment->id,
                'body' => $comment->body,
                'author' => $comment->user ? ['id' => $comment->user->id, 'name' => $comment->user->name] : null,
                'created_at' => $comment->created_at?->toIso8601String(),
            ])->values()->all();

            $data['permissions'] = [
                'accept' => $user->can('accept', $task) && $task->assignee_id !== $user->id,
                'change_status' => $user->can('changeStatus', $task),
                'allowed_statuses' => $this->allowedStatuses($task, $user),
                'comment' => $user->can('comment', $task),
                'update' => $user->can('update', $task),
                'delete' => $user->can('delete', $task),
            ];
        }

        return $data;
    }

    /**
     * @return list<string>
     */
    protected function allowedStatuses(Task $task, User $user): array
    {
        if ($user->can('update', $task)) {
            return array_map(fn (TaskStatus $s) => $s->value, TaskStatus::cases());
        }

        if (! $user->can('changeStatus', $task) || $task->status === TaskStatus::Cancelled) {
            return [];
        }

        return array_map(fn (TaskStatus $s) => $s->value, TaskStatus::forAssignee());
    }
}
