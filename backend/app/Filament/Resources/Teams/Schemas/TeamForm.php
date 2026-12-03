<?php

namespace App\Filament\Resources\Teams\Schemas;

use App\Enums\UserRole;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class TeamForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label('Название')->required()->maxLength(255),
                Select::make('lead_id')
                    ->label('Руководитель команды')
                    ->relationship('lead', 'name', fn (Builder $query) => $query->whereIn('role', [UserRole::Admin, UserRole::Manager]))
                    ->helperText('Видит задачи команды и получает уведомления о просрочках.')
                    ->searchable()
                    ->preload(),
                Select::make('members')
                    ->label('Участники')
                    ->relationship('members', 'name')
                    ->multiple()
                    ->preload()
                    ->columnSpanFull(),
            ]);
    }
}
