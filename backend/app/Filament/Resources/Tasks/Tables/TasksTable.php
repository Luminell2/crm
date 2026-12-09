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
                    ->label('Срок')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->color(fn (Task $record) => $record->isOverdue() ? 'danger' : null)
                    ->icon(fn (Task $record) => $record->isOverdue() ? 'heroicon-m-exclamation-triangle' : null)
                    ->iconColor(fn (Task $record) => $record->isOverdue() ? 'danger' : null),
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
                    ->query(fn (Builder $query) => $query->open()->where('due_at', '<', now())),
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
