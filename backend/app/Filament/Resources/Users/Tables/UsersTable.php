<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\UserRole;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('ФИО')->searchable()->sortable(),
                TextColumn::make('email')->label('Логин')->searchable(),
                TextColumn::make('role')->label('Роль')->badge(),
                TextColumn::make('position')->label('Должность')->placeholder('—')->toggleable(),
                TextColumn::make('manager.name')->label('Руководитель')->placeholder('—'),
                TextColumn::make('teams.name')->label('Команды')->badge()->toggleable(),
                IconColumn::make('is_active')->label('Активен')->boolean(),
            ])
            ->filters([
                SelectFilter::make('role')->label('Роль')->options(UserRole::class),
                TernaryFilter::make('is_active')->label('Активен'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
