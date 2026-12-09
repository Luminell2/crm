<?php

namespace App\Filament\Resources\Tasks\Tables;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\Task;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TasksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('due_at')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['team', 'assignee']))
            ->columns([
                TextColumn::make('title')
                    ->label('Название')
                    ->searchable()
                    ->limit(60)
                    ->weight('medium')
                    ->description(fn (Task $record) => $record->team?->name),
                TextColumn::make('assignee.name')
                    ->label('Ответственный')
                    ->placeholder('Общая')
                    ->searchable(),
                TextColumn::make('team.name')
                    ->label('Команда')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('priority')
                    ->label('Приоритет')
                    ->badge()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Статус')
                    ->badge()
                    ->sortable(),
                TextColumn::make('due_at')
                    ->label('Срок / актуальность')
                    ->formatStateUsing(function (Task $record): string {
                        if ($record->isBacklog()) {
                            return $record->relevant_until
                                ? 'Актуально до '.$record->relevant_until->format('d.m.Y')
                                : 'Без срока';
                        }

                        return $record->due_at
                            ? $record->due_at->timezone(config('app.timezone'))->format('d.m.Y H:i')
                            : 'Без дедлайна';
                    })
                    ->placeholder('Без дедлайна')
                    ->sortable()
                    ->color(fn (Task $record) => match (true) {
                        $record->isOverdue() => 'danger',
                        $record->isRelevanceExpired() => 'warning',
                        default => null,
                    })
                    ->icon(fn (Task $record) => match (true) {
                        $record->isOverdue() => 'heroicon-m-exclamation-triangle',
                        $record->isRelevanceExpired() => 'heroicon-m-clock',
                        default => null,
                    })
                    ->iconColor(fn (Task $record) => match (true) {
                        $record->isOverdue() => 'danger',
                        $record->isRelevanceExpired() => 'warning',
                        default => null,
                    })
                    ->description(fn (Task $record): ?string => $record->isRelevanceExpired() ? 'Проверить актуальность' : null),
                TextColumn::make('creator.name')
                    ->label('Постановщик')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Создана')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Статус')->options(TaskStatus::class)->multiple(),
                SelectFilter::make('priority')->label('Приоритет')->options(TaskPriority::class)->multiple(),
                SelectFilter::make('assignee')
                    ->label('Ответственный')
                    ->relationship('assignee', 'name')
                    ->searchable()
                    ->preload()
                    ->visible(fn (): bool => (bool) auth()->user()?->canManageTasks()),
                SelectFilter::make('team')
                    ->label('Команда')
                    ->relationship('team', 'name')
                    ->visible(fn (): bool => (bool) auth()->user()?->canManageTasks()),
                Filter::make('overdue')
                    ->label('Только просроченные')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->open()->whereNotNull('due_at')->where('due_at', '<', now())),
                TrashedFilter::make()
                    ->visible(fn (): bool => (bool) auth()->user()?->canManageTasks()),
            ])
            // The row opens the task; view and edit live in a menu instead of two links per row.
            ->recordUrl(fn (Task $record) => TaskResource::getUrl('view', ['record' => $record]))
            ->recordClasses(fn (Task $record) => 'crm-task-row crm-task-id-'.$record->id)
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                ]),
            ])
            ->toolbarActions([
                // Each selected record is checked against TaskPolicy, not just the *Any ability.
                BulkActionGroup::make([
                    DeleteBulkAction::make()->authorizeIndividualRecords('delete'),
                    ForceDeleteBulkAction::make()->authorizeIndividualRecords('forceDelete'),
                    RestoreBulkAction::make()->authorizeIndividualRecords('restore'),
                ]),
            ]);
    }
}
