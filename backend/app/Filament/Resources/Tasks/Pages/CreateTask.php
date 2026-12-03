<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Filament\Resources\Tasks\Concerns\RegistersUploadedAttachments;
use App\Filament\Resources\Tasks\TaskResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateTask extends CreateRecord
{
    use RegistersUploadedAttachments;

    protected static string $resource = TaskResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        [$data, $uploads] = $this->pullUploads($data);
        $data['creator_id'] = auth()->id();

        return DB::transaction(function () use ($data, $uploads) {
            $task = parent::handleRecordCreation($data);
            $this->registerUploads($task, $uploads);

            return $task;
        });
    }
}
