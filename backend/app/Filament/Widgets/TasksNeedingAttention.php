<?php

namespace App\Filament\Widgets;

use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** Open tasks a manager should look at today: overdue, due within a day, or waiting for review. */
class TasksNeedingAttention extends TableWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Требуют внимания';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Task::query()
                ->visibleTo(auth()->user())
                ->with(['assignee', 'team'])
                ->open()
                ->where(fn (Builder $q) => $q
                    ->where(fn (Builder $due) => $due->whereNotNull('due_at')->where('due_at', '<', now()->addDay()))
                    ->orWhere('status', TaskStatus::OnReview))
                ->orderBy('due_at')
                // A short to-do list, not a browser: the full list is one click away.
                ->limit(10))
            ->paginated(false)
            ->headerActions([
                Action::make('all')
                    ->label('Все задачи')
                    ->link()
                    ->url(TaskResource::getUrl('index', ['tab' => 'open'])),
            ])
            ->recordUrl(fn (Task $record) => TaskResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Всё под контролем')
            ->emptyStateDescription('Нет просроченных задач, задач на сегодня и задач на проверке.')
            ->emptyStateIcon('heroicon-o-check-badge')
            ->columns([
                TextColumn::make('title')
                    ->label('Задача')
                    ->weight('medium')
                    ->limit(60)
                    ->description(fn (Task $record) => $record->team?->name),
                TextColumn::make('assignee.name')->label('Ответственный')->placeholder('Общая'),
                TextColumn::make('priority')->label('Приоритет')->badge(),
                TextColumn::make('status')->label('Статус')->badge(),
                TextColumn::make('due_at')
                    ->label('Срок')
                    ->dateTime('d.m.Y H:i')
                    ->color(fn (Task $record) => $record->isOverdue() ? 'danger' : null)
                    ->icon(fn (Task $record) => $record->isOverdue() ? 'heroicon-m-exclamation-triangle' : null)
                    ->iconColor(fn (Task $record) => $record->isOverdue() ? 'danger' : null),
            ]);
    }
}
