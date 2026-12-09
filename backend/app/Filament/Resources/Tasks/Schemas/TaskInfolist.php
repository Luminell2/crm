<?php

namespace App\Filament\Resources\Tasks\Schemas;

use App\Models\Task;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class TaskInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Задача')
                    ->columnSpan(2)
                    ->schema([
                        TextEntry::make('title')->label('Название')->weight('bold'),
                        TextEntry::make('description')->label('Описание')->placeholder('—')->prose(),
                    ]),
                Section::make('Исполнение')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('assignee.name')->label('Ответственный')->placeholder('Общая задача'),
                        TextEntry::make('team.name')->label('Команда')->placeholder('—'),
                        TextEntry::make('creator.name')->label('Постановщик'),
                        TextEntry::make('priority')->label('Приоритет')->badge(),
                        TextEntry::make('status')->label('Статус')->badge(),
                        TextEntry::make('due_at')
                            ->label('Срок')
                            ->dateTime('d.m.Y H:i')
                            ->placeholder('Без дедлайна')
                            ->color(fn (Task $record) => $record->isOverdue() ? 'danger' : null)
                            ->helperText(fn (Task $record) => $record->isOverdue() ? 'Просрочена' : null),
                        TextEntry::make('relevant_until')
                            ->label('Дата актуальности')
                            ->date('d.m.Y')
                            ->placeholder('—')
                            ->visible(fn (Task $record): bool => $record->isBacklog() || $record->relevant_until !== null)
                            ->color(fn (Task $record) => $record->isRelevanceExpired() ? 'warning' : null)
                            ->helperText(fn (Task $record) => $record->isRelevanceExpired() ? 'Проверить актуальность' : null),
                        TextEntry::make('accepted_at')->label('Принята в работу')->dateTime('d.m.Y H:i')->placeholder('—'),
                        TextEntry::make('completed_at')->label('Выполнена')->dateTime('d.m.Y H:i')->placeholder('—'),
                    ]),
            ]);
    }
}
