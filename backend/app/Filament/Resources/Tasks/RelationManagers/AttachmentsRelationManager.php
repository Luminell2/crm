<?php

namespace App\Filament\Resources\Tasks\RelationManagers;

use App\Enums\AttachmentKind;
use App\Models\TaskAttachment;
use App\Services\TaskAttachmentService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Number;

class AttachmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'attachments';

    protected static ?string $title = 'Файлы';

    protected static ?string $modelLabel = 'файл';

    protected static ?string $pluralModelLabel = 'файлы';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('kind')
                    ->label('Тип')
                    ->options(function (): array {
                        $canManage = auth()->user()?->can('update', $this->getOwnerRecord()) ?? false;
                        $kinds = $canManage ? AttachmentKind::cases() : [AttachmentKind::Result];
                        $options = [];
                        foreach ($kinds as $kind) {
                            $options[$kind->value] = $kind->getLabel();
                        }

                        return $options;
                    })
                    ->default(fn (): string => (auth()->user()?->can('update', $this->getOwnerRecord()) ?? false)
                        ? AttachmentKind::Attachment->value
                        : AttachmentKind::Result->value)
                    ->required(),
                FileUpload::make('path')
                    ->label('Файл')
                    ->disk(config('crm.attachments_disk'))
                    ->directory('tasks/uploads')
                    ->visibility('private')
                    ->preventFilePathTampering()
                    ->storeFileNamesIn('original_name')
                    ->maxSize(config('crm.max_upload_kb'))
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('original_name')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('original_name')->label('Имя')->searchable()->icon('heroicon-m-paper-clip'),
                TextColumn::make('kind')->label('Тип')->badge(),
                TextColumn::make('user.name')->label('Загрузил')->placeholder('—'),
                TextColumn::make('size')->label('Размер')->formatStateUsing(fn (int $state) => Number::fileSize($state)),
                TextColumn::make('created_at')->label('Загружен')->dateTime('d.m.Y H:i'),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Тип')->options(AttachmentKind::class),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Прикрепить файл')
                    ->authorize(fn (): bool => auth()->user()?->can('attach', $this->getOwnerRecord()) ?? false)
                    ->using(function (array $data) {
                        $kind = AttachmentKind::from($data['kind'] instanceof AttachmentKind ? $data['kind']->value : $data['kind']);
                        if (! (auth()->user()?->can('update', $this->getOwnerRecord()) ?? false)) {
                            $kind = AttachmentKind::Result;
                        }

                        return app(TaskAttachmentService::class)->register(
                            $this->getOwnerRecord(),
                            $data['path'],
                            $data['original_name'] ?? basename($data['path']),
                            auth()->user(),
                            $kind,
                        );
                    }),
            ])
            ->recordActions([
                Action::make('download')
                    ->label('Скачать')
                    ->icon('heroicon-m-arrow-down-tray')
                    ->url(fn (TaskAttachment $record) => route('attachments.download', $record))
                    ->openUrlInNewTab(),
                DeleteAction::make()
                    ->authorize(fn (TaskAttachment $record): bool => auth()->user()?->can('deleteAttachment', [$this->getOwnerRecord(), $record]) ?? false),
            ]);
    }
}
