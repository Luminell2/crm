<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\UserRole;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->label('ФИО')->required()->maxLength(255),
                TextInput::make('email')->label('Логин (e-mail)')->email()->required()->unique(ignoreRecord: true),
                TextInput::make('password')
                    ->label('Пароль')
                    ->password()
                    ->revealable()
                    ->minLength(8)
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->helperText(fn (string $operation) => $operation === 'edit' ? 'Оставьте пустым, чтобы не менять.' : null),
                TextInput::make('position')->label('Должность')->maxLength(255),
                Select::make('role')->label('Роль')->options(UserRole::class)->default(UserRole::Employee)->required(),
                Select::make('manager_id')
                    ->label('Руководитель')
                    ->helperText('Получает уведомление, если сотрудник не выполнил задачу в срок.')
                    ->relationship('manager', 'name', fn (Builder $query) => $query->whereIn('role', [UserRole::Admin, UserRole::Manager]))
                    ->searchable()
                    ->preload(),
                Select::make('teams')->label('Команды')->relationship('teams', 'name')->multiple()->preload(),
                Toggle::make('is_active')->label('Активен')->default(true),
            ]);
    }
}
