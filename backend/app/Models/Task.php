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

#[Fillable(['title', 'description', 'creator_id', 'assignee_id', 'team_id', 'priority', 'status', 'due_at'])]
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

    public function isOverdue(): bool
    {
        return ! $this->status->isClosed() && $this->due_at->isPast();
    }

    /**
     * Tasks a user may see: their own, unassigned tasks of their teams and,
     * for managers, tasks they created or that belong to their people/teams.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('assignee_id', $user->id)
                ->orWhere(fn (Builder $shared) => $shared
                    ->whereNull('assignee_id')
                    ->whereIn('team_id', $user->teams()->select('teams.id')));

            if ($user->canManageTasks()) {
                $q->orWhere('creator_id', $user->id)
                    ->orWhereIn('assignee_id', $user->subordinates()->select('id'))
                    ->orWhereIn('team_id', $user->ledTeams()->select('id'));
            }
        });
    }

    public function scopeShared(Builder $query): Builder
    {
        return $query->whereNull('assignee_id')->whereNotNull('team_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', TaskStatus::open());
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
