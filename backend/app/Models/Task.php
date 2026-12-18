<?php

namespace App\Models;

use App\Enums\AttachmentKind;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Observers\TaskObserver;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

#[Fillable(['title', 'description', 'creator_id', 'assignee_id', 'team_id', 'priority', 'status', 'due_at', 'relevant_until'])]
#[ObservedBy(TaskObserver::class)]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory, SoftDeletes;

    protected $attributes = [
        'priority' => 'medium',
        'status' => 'new',
    ];

    protected function casts(): array
    {
        return [
            'priority' => TaskPriority::class,
            'status' => TaskStatus::class,
            'due_at' => 'datetime',
            'relevant_until' => 'date',
            'accepted_at' => 'datetime',
            'completed_at' => 'datetime',
            'reminded_day_before_at' => 'datetime',
            'reminded_due_day_at' => 'datetime',
            'overdue_notified_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->oldest();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class);
    }

    public function isShared(): bool
    {
        return $this->assignee_id === null && $this->team_id !== null;
    }

    public function isBacklog(): bool
    {
        return $this->status === TaskStatus::Backlog;
    }

    public function isOnReview(): bool
    {
        return $this->status === TaskStatus::OnReview;
    }

    public function isOverdue(): bool
    {
        return ! $this->status->isClosed()
            && ! $this->isBacklog()
            && ! $this->isOnReview()
            && $this->due_at !== null
            && $this->due_at->isPast();
    }

    public function isRelevanceExpired(): bool
    {
        return $this->isBacklog()
            && $this->relevant_until !== null
            && $this->relevant_until->endOfDay()->isPast();
    }

    /**
     * Full team visibility: every active user can see all tasks in the workspace.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }

        return $query;
    }

    public function scopeShared(Builder $query): Builder
    {
        return $query->whereNull('assignee_id')->whereNotNull('team_id');
    }

    public function scopeBacklog(Builder $query): Builder
    {
        return $query->where('status', TaskStatus::Backlog);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', TaskStatus::open());
    }

    public function scopeOverdue(Builder $query, ?\DateTimeInterface $at = null): Builder
    {
        return $query
            ->open()
            ->where('status', '!=', TaskStatus::OnReview)
            ->whereNotNull('due_at')
            ->where('due_at', '<', $at ?? now());
    }

    public function results(): HasMany
    {
        return $this->attachments()->where('kind', AttachmentKind::Result);
    }

    /**
     * People who must hear about this task being late: the assignee's
     * manager, the team lead and the creator (unless they are the assignee).
     *
     * @return Collection<int, User>
     */
    public function supervisors(): Collection
    {
        return collect([
            $this->assignee?->manager,
            $this->team?->lead,
            $this->creator,
        ])
            ->filter()
            ->reject(fn (User $u) => $u->id === $this->assignee_id)
            ->unique('id')
            ->values();
    }
}
