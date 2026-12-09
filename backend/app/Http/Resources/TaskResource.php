<?php

namespace App\Http\Resources;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Task */
class TaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'priority' => $this->priority->value,
            'priority_label' => $this->priority->getLabel(),
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'due_at' => $this->due_at?->toIso8601String(),
            'relevant_until' => $this->relevant_until?->toDateString(),
            'is_backlog' => $this->isBacklog(),
            'is_overdue' => $this->isOverdue(),
            'is_relevance_expired' => $this->isRelevanceExpired(),
            'is_shared' => $this->isShared(),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'creator' => $this->whenLoaded('creator', fn () => ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? ['id' => $this->assignee->id, 'name' => $this->assignee->name] : null),
            'team' => $this->whenLoaded('team', fn () => $this->team ? new TeamResource($this->team) : null),
            'attachments_count' => $this->whenCounted('attachments'),
            'comments_count' => $this->whenCounted('comments'),
            'attachments' => AttachmentResource::collection($this->whenLoaded('attachments')),
            'comments' => CommentResource::collection($this->whenLoaded('comments')),
            // Detail view only: what the current user may do, so the app hides buttons accordingly.
            'permissions' => $this->when($user !== null && $this->relationLoaded('comments'), fn () => [
                'accept' => $user->can('accept', $this->resource) && $this->assignee_id !== $user->id,
                'change_status' => $user->can('changeStatus', $this->resource),
                'allowed_statuses' => $this->allowedStatuses($user),
                'comment' => $user->can('comment', $this->resource),
                'attach' => $user->can('attach', $this->resource),
                'update' => $user->can('update', $this->resource),
            ]),
        ];
    }

    /** @return list<string> */
    private function allowedStatuses(User $user): array
    {
        if ($user->can('update', $this->resource)) {
            return array_map(fn (TaskStatus $s) => $s->value, TaskStatus::cases());
        }

        if (! $user->can('changeStatus', $this->resource) || $this->status === TaskStatus::Cancelled) {
            return [];
        }

        return array_map(fn (TaskStatus $s) => $s->value, TaskStatus::forAssignee());
    }
}
