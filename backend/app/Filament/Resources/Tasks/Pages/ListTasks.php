<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Enums\TaskStatus;
use App\Filament\Pages\TasksKanban;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskWorkflow;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class ListTasks extends ListRecords
{
    protected static string $resource = TaskResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kanbanView')
                ->label('Канбан')
                ->icon(Heroicon::OutlinedViewColumns)
                ->color('gray')
                ->url(TasksKanban::getUrl()),
            CreateAction::make(),
        ];
    }

    public function getFooter(): ?View
    {
        return view('filament.resources.tasks.list-drag-drop');
    }

    public function moveTaskToTab(int $taskId, string $targetTab): void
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
            match ($targetTab) {
                'backlog' => $this->moveToBacklog($task, $user, $workflow),
                'open' => $this->moveToOpen($task, $user, $workflow),
                'overdue' => $this->moveToOverdue($task, $user, $workflow),
                'review' => $this->moveToStatus($task, $user, $workflow, TaskStatus::OnReview, 'На проверке'),
                'shared' => $this->moveToShared($task, $user),
                'done' => $this->moveToStatus($task, $user, $workflow, TaskStatus::Done, 'Выполненные'),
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

    /** The questions a manager opens the list with, one click each; the dashboard links here by key. */
    public function getTabs(): array
    {
        $count = fn (callable $scope) => $scope(TaskResource::getEloquentQuery())->count();
        $backlog = fn (Builder $query) => $query->backlog();
        $overdue = fn (Builder $query) => $query->open()->whereNotNull('due_at')->where('due_at', '<', now());
        $review = fn (Builder $query) => $query->where('status', TaskStatus::OnReview);
        $shared = fn (Builder $query) => $query->open()->shared();

        return [
            'all' => Tab::make('Все'),
            'backlog' => Tab::make('Бэклог')
                ->modifyQueryUsing($backlog)
                ->badge($count($backlog) ?: null)
                ->badgeColor('primary'),
            'open' => Tab::make('Открытые')->modifyQueryUsing(fn (Builder $query) => $query->open()),
            'overdue' => Tab::make('Просроченные')
                ->modifyQueryUsing($overdue)
                ->badge($count($overdue) ?: null)
                ->badgeColor('danger'),
            'review' => Tab::make('На проверке')
                ->modifyQueryUsing($review)
                ->badge($count($review) ?: null)
                ->badgeColor('warning'),
            'shared' => Tab::make('Общие, не взяты')
                ->modifyQueryUsing($shared)
                ->badge($count($shared) ?: null),
            'done' => Tab::make('Выполненные')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', TaskStatus::Done)),
        ];
    }

    private function moveToBacklog(Task $task, User $user, TaskWorkflow $workflow): void
    {
        if (! $user->can('changeStatus', $task)) {
            Notification::make()->title('Недостаточно прав для переноса в бэклог')->danger()->send();

            return;
        }

        if ($task->status !== TaskStatus::Backlog) {
            $workflow->changeStatus($task, $user, TaskStatus::Backlog);
        }

        if ($task->due_at !== null && $user->can('update', $task)) {
            $task->update(['due_at' => null]);
        }

        Notification::make()
            ->title('Задача перенесена в «Бэклог»')
            ->body("«{$task->title}» (без дедлайна)")
            ->success()
            ->send();
    }

    private function moveToOpen(Task $task, User $user, TaskWorkflow $workflow): void
    {
        if (! $user->can('changeStatus', $task)) {
            Notification::make()->title('Недостаточно прав для смены статуса')->danger()->send();

            return;
        }

        $wasOverdue = $task->isOverdue();

        if ($task->status !== TaskStatus::InProgress && $task->status !== TaskStatus::New) {
            $workflow->changeStatus($task, $user, TaskStatus::InProgress);
        }

        // If dragged back out of "Просроченные", push the deadline to tomorrow so it leaves the overdue bucket.
        if ($wasOverdue && $user->can('update', $task)) {
            $newDue = now()->addDay();
            $task->update(['due_at' => $newDue]);

            Notification::make()
                ->title('Задача возвращена в «Открытые»')
                ->body("«{$task->title}» · новый срок: ".$newDue->timezone(config('app.timezone'))->format('d.m.Y H:i'))
                ->success()
                ->send();

            return;
        }

        Notification::make()
            ->title('Задача перенесена в «Открытые»')
            ->body("«{$task->title}» → В работе")
            ->success()
            ->send();
    }

    private function moveToOverdue(Task $task, User $user, TaskWorkflow $workflow): void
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

    private function moveToShared(Task $task, User $user): void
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

    private function moveToStatus(
        Task $task,
        User $user,
        TaskWorkflow $workflow,
        TaskStatus $status,
        string $tabLabel,
    ): void {
        if (! $user->can('changeStatus', $task)) {
            Notification::make()->title('Недостаточно прав для смены статуса')->danger()->send();

            return;
        }

        if ($task->status === $status) {
            return;
        }

        $workflow->changeStatus($task, $user, $status);

        Notification::make()
            ->title("Задача перенесена в «{$tabLabel}»")
            ->body("«{$task->title}» → {$status->getLabel()}")
            ->success()
            ->send();
    }
}
