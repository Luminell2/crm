<?php

namespace App\Filament\Resources\Tasks\Schemas;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class TaskForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Задача')
                    ->columnSpan(2)
                    ->schema([
                        TextInput::make('title')
                            ->label('Название')
                            ->required()
                            ->maxLength(255),
                        Textarea::make('description')
                            ->label('Подробное описание')
                            ->rows(8),
                        FileUpload::make('new_attachments')
                            ->label('Файлы и скриншоты')
                            ->multiple()
                            ->disk(config('crm.attachments_disk'))
                            ->directory('tasks/uploads')
                            ->visibility('private')
                            ->preventFilePathTampering()
                            ->storeFileNamesIn('new_attachment_names')
                            ->maxSize(config('crm.max_upload_kb'))
                            ->maxFiles(20)
                            ->helperText('Уже прикреплённые файлы — во вкладке «Файлы» ниже.')
                            ->dehydrated(),
                    ]),
                Section::make('Исполнение')
                    ->columnSpan(1)
                    ->schema([
                        Select::make('assignee_id')
                            ->label('Ответственный сотрудник')
                            ->relationship('assignee', 'name', fn (Builder $query) => $query->where('is_active', true))
                            ->searchable()
                            ->preload()
                            ->requiredWithout('team_id')
                            ->validationMessages(['required_without' => 'Укажите ответственного или команду.']),
                        Select::make('team_id')
                            ->label('Команда')
                            ->relationship('team', 'name')
                            ->preload()
                            ->helperText('Без ответственного задача станет общей: её сможет взять любой участник команды.'),
                        DateTimePicker::make('due_at')
                            ->label('Дата и время выполнения')
                            ->seconds(false)
                            ->required()
                            ->after(fn (string $operation) => $operation === 'create' ? 'now' : null),
                        ToggleButtons::make('priority')
                            ->label('Приоритет')
                            ->options(TaskPriority::class)
                            ->default(TaskPriority::Medium)
                            ->inline()
                            ->required(),
                        Select::make('status')
                            ->label('Статус')
                            ->options(TaskStatus::class)
                            ->default(TaskStatus::New)
                            ->required()
                            ->hiddenOn('create'),
                    ]),
            ]);
    }
}
