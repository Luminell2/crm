<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Filament\Resources\Tasks\Concerns\RegistersUploadedAttachments;
use App\Filament\Resources\Tasks\TaskResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditTask extends EditRecord
{
    use RegistersUploadedAttachments;

    protected static string $resource = TaskResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        [$data, $uploads] = $this->pullUploads($data);

        return DB::transaction(function () use ($record, $data, $uploads) {
            $record = parent::handleRecordUpdate($record, $data);
            $this->registerUploads($record, $uploads);

            return $record;
        });
    }

    protected function afterSave(): void
    {
        // The page stays open after saving; registered uploads must not be submitted twice.
        $this->data['new_attachments'] = [];
        $this->data['new_attachment_names'] = [];
    }
}
