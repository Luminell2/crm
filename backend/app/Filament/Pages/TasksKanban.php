<?php

namespace App\Filament\Pages;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskWorkflow;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class TasksKanban extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedViewColumns;

    protected static ?string $navigationLabel = 'Канбан';

    protected static ?string $title = 'Канбан-доска задач';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.tasks-kanban';

    public string $search = '';

    public string $scope = 'all';

    public string $priority = 'all';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('listView')
                ->label('Таблица')
                ->icon(Heroicon::OutlinedTableCells)
                ->color('gray')
                ->url(TaskResource::getUrl('index')),
            Action::make('createTask')
                ->label('Создать')
                ->icon(Heroicon::OutlinedPlus)
                ->url(TaskResource::getUrl('create'))
                ->visible(fn (): bool => auth()->user()?->can('create', Task::class) ?? false),
        ];
    }

    public function moveTask(int $taskId, string $targetStatus): void
    {
        $status = TaskStatus::tryFrom($targetStatus);
        if ($status === null) {
            return;
        }

        /** @var User $user */
        $user = auth()->user();

        $task = Task::query()->visibleTo($user)->find($taskId);
        if (! $task instanceof Task) {
            Notification::make()
                ->title('Задача не найдена')
                ->danger()
                ->send();

            return;
        }

        if ($task->status === $status) {
            return;
        }

        if (! $user->can('changeStatus', $task)) {
            Notification::make()
                ->title('Недостаточно прав для смены статуса')
                ->danger()
                ->send();

            return;
        }

        try {
            app(TaskWorkflow::class)->changeStatus($task, $user, $status);
        } catch (ValidationException $e) {
            Notification::make()
                ->title('Не удалось перенести задачу')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title('Статус обновлён')
            ->body("«{$task->title}» → {$status->getLabel()}")
            ->success()
            ->send();
    }

    public function moveTaskToBucket(int $taskId, string $bucket): void
    {
        /** @var User $user */
        $user = auth()->user();

        $task = Task::query()->visibleTo($user)->find($taskId);
        if (! $task instanceof Task) {
            Notification::make()->title('Задача не найдена')->danger()->send();

            return;
        }

        $workflow = app(TaskWorkflow::class);

        try {
            match ($bucket) {
                'overdue' => $this->markOverdue($task, $user, $workflow),
                'shared' => $this->markShared($task, $user),
                'mine' => $this->assignToMe($task, $user, $workflow),
                'all' => $this->clearOverdue($task, $user),
                default => null,
            };
        } catch (ValidationException $e) {
            Notification::make()
                ->title('Не удалось перенести задачу')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    private function markOverdue(Task $task, User $user, TaskWorkflow $workflow): void
    {
        if (! $user->can('update', $task)) {
            Notification::make()->title('Недостаточно прав для изменения срока задачи')->danger()->send();

            return;
        }

        if ($task->status->isClosed()) {
            $workflow->changeStatus($task, $user, TaskStatus::InProgress);
        }

        if ($task->due_at === null || ! $task->due_at->isPast()) {
            $task->update(['due_at' => now()->subMinute()]);
        }

        Notification::make()
            ->title('Задача перенесена в «Просроченные»')
            ->body("«{$task->title}» (срок переведён в прошедшее время)")
            ->warning()
            ->send();
    }

    private function markShared(Task $task, User $user): void
    {
        if (! $user->can('update', $task)) {
            Notification::make()->title('Недостаточно прав для перевода задачи в общие')->danger()->send();

            return;
        }

        if ($task->team_id === null) {
            Notification::make()
                ->title('У задачи не указана команда')
                ->body('Сначала выберите команду в карточке задачи, чтобы перевести её в «Общие, не взяты».')
                ->warning()
                ->send();

            return;
        }

        $updates = ['assignee_id' => null];
        if ($task->status->isClosed()) {
            $updates['status'] = TaskStatus::New;
        }

        $task->update($updates);

        Notification::make()
            ->title('Задача перенесена в «Общие, не взяты»')
            ->body("«{$task->title}» доступна команде «{$task->team?->name}»")
            ->success()
            ->send();
    }

    private function assignToMe(Task $task, User $user, TaskWorkflow $workflow): void
    {
        if ($task->assignee_id === $user->id) {
            return;
        }

        if ($user->can('accept', $task)) {
            $workflow->accept($task, $user);
        } elseif ($user->can('update', $task)) {
            $task->update(['assignee_id' => $user->id]);
        } else {
            Notification::make()->title('Недостаточно прав для назначения задачи')->danger()->send();

            return;
        }

        Notification::make()
            ->title('Задача назначена на вас')
            ->body("«{$task->title}» → {$user->name}")
            ->success()
            ->send();
    }

    private function clearOverdue(Task $task, User $user): void
    {
        if (! $task->isOverdue()) {
            return;
        }

        if (! $user->can('update', $task)) {
            Notification::make()->title('Недостаточно прав для изменения срока задачи')->danger()->send();

            return;
        }

        $newDue = now()->addDay();
        $task->update(['due_at' => $newDue]);

        Notification::make()
            ->title('Просрочка снята')
            ->body("«{$task->title}» · новый срок: ".$newDue->timezone(config('app.timezone'))->format('d.m.Y H:i'))
            ->success()
            ->send();
    }

    /**
     * @return list<array{status: TaskStatus, tasks: Collection<int, Task>}>
     */
    public function getColumns(): array
    {
        /** @var User $user */
        $user = auth()->user();

        $tasks = $this->filteredQuery($user)
            ->with(['assignee', 'team'])
            ->withCount(['comments', 'attachments'])
            ->orderBy('due_at')
            ->get()
            ->groupBy(fn (Task $task) => $task->status->value);

        return array_map(
            fn (TaskStatus $status) => [
                'status' => $status,
                'tasks' => $tasks->get($status->value, collect()),
            ],
            TaskStatus::cases(),
        );
    }

    public function getOverdueCount(): int
    {
        /** @var User $user */
        $user = auth()->user();

        return Task::query()
            ->visibleTo($user)
            ->open()
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->count();
    }

    /**
     * @return array<string, string>
     */
    public function getPriorityOptions(): array
    {
        $options = ['all' => 'Все приоритеты'];
        foreach (TaskPriority::cases() as $priority) {
            $options[$priority->value] = $priority->getLabel();
        }

        return $options;
    }

    public function canMove(Task $task): bool
    {
        /** @var User $user */
        $user = auth()->user();

        return $user->can('changeStatus', $task) || $user->can('accept', $task);
    }

    public function taskUrl(Task $task): string
    {
        return TaskResource::getUrl('view', ['record' => $task]);
    }

    /**
     * @return Builder<Task>
     */
    private function filteredQuery(User $user): Builder
    {
        $search = trim($this->search);

        return Task::query()
            ->visibleTo($user)
            ->when($this->scope === 'overdue', fn (Builder $q) => $q->open()->whereNotNull('due_at')->where('due_at', '<', now()))
            ->when($this->scope === 'shared', fn (Builder $q) => $q->open()->shared())
            ->when($this->scope === 'mine', fn (Builder $q) => $q->where('assignee_id', $user->id))
            ->when(
                $this->priority !== 'all' && TaskPriority::tryFrom($this->priority) !== null,
                fn (Builder $q) => $q->where('priority', $this->priority),
            )
            ->when($search !== '', function (Builder $q) use ($search) {
                $pattern = '%'.addcslashes($search, '%_\\').'%';
                if ($q->getConnection()->getDriverName() === 'sqlite') {
                    $q->whereRaw("title like ? escape '\\'", [$pattern]);
                } else {
                    $q->whereLike('title', $pattern, caseSensitive: false);
                }
            });
    }
}
