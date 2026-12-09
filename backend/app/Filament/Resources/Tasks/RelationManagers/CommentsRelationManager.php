<?php

namespace App\Filament\Resources\Tasks\RelationManagers;

use App\Services\TaskWorkflow;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CommentsRelationManager extends RelationManager
{
    protected static string $relationship = 'comments';

    protected static ?string $title = 'Комментарии';

    protected static ?string $modelLabel = 'комментарий';

    protected static ?string $pluralModelLabel = 'комментарии';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Textarea::make('body')
                    ->label('Комментарий')
                    ->required()
                    ->maxLength(5000)
                    ->rows(4)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('body')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('Автор')->weight('medium'),
                TextColumn::make('body')->label('Текст')->wrap(),
                TextColumn::make('created_at')->label('Дата')->dateTime('d.m.Y H:i'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Добавить комментарий')
                    ->using(fn (array $data) => app(TaskWorkflow::class)->comment($this->getOwnerRecord(), auth()->user(), $data['body'])),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->authorize(fn ($record): bool => $record->user_id === auth()->id() || (bool) auth()->user()?->isAdmin()),
            ]);
    }
}
