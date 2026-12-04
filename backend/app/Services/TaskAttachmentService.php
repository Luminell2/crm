<?php

namespace App\Services;

use App\Enums\AttachmentKind;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TaskAttachmentService
{
    public function store(Task $task, UploadedFile $file, ?User $user, AttachmentKind $kind): TaskAttachment
    {
        $disk = config('crm.attachments_disk');
        $extension = $file->getClientOriginalExtension() ?: $file->extension();
        $name = Str::uuid().($extension ? '.'.strtolower($extension) : '');

        $path = $file->storeAs("tasks/{$task->id}/{$kind->value}", $name, ['disk' => $disk]);

        if ($path === false) {
            throw new \RuntimeException("Could not store file on disk [{$disk}].");
        }

        $connection = $task->getConnection();
        if ($connection->transactionLevel() > 0) {
            $connection->afterRollBack(function () use ($disk, $path): void {
                Storage::disk($disk)->delete($path);
            });
        }

        try {
            return $task->attachments()->create([
                'user_id' => $user?->id,
                'kind' => $kind,
                'disk' => $disk,
                'path' => $path,
                'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
        } catch (\Throwable $e) {
            Storage::disk($disk)->delete($path);
            throw $e;
        }
    }

    /**
     * Register a file Filament's FileUpload already put on the disk.
     *
     * The path arrives from Livewire state, so it is only trusted when it sits in
     * the panel's upload area and nobody owns it yet. The file is then moved
     * next to the task's other files.
     */
    public function register(Task $task, string $path, string $originalName, ?User $user, AttachmentKind $kind): TaskAttachment
    {
        $disk = config('crm.attachments_disk');
        $storage = Storage::disk($disk);

        $inUploadArea = preg_match('#^tasks/(uploads|'.$task->id.'/uploads)/[^/]+$#', $path) === 1;
        if (! $inUploadArea || TaskAttachment::query()->where('disk', $disk)->where('path', $path)->exists() || ! $storage->exists($path)) {
            throw ValidationException::withMessages(['attachments' => 'Файл не найден, загрузите его заново.']);
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $target = "tasks/{$task->id}/{$kind->value}/".Str::uuid().($extension ? '.'.$extension : '');
        $storage->move($path, $target);

        $revert = function () use ($disk, $path, $target): void {
            $storage = Storage::disk($disk);
            if (! $storage->exists($target)) {
                return;
            }
            if (! $storage->exists($path)) {
                $storage->move($target, $path);
            } else {
                $storage->delete($target);
            }
        };

        $connection = $task->getConnection();
        if ($connection->transactionLevel() > 0) {
            $connection->afterRollBack($revert);
        }

        try {
            return $task->attachments()->create([
                'user_id' => $user?->id,
                'kind' => $kind,
                'disk' => $disk,
                'path' => $target,
                'original_name' => Str::limit($originalName, 250, ''),
                'mime_type' => $storage->mimeType($target) ?: null,
                'size' => $storage->size($target),
            ]);
        } catch (\Throwable $e) {
            $revert();
            throw $e;
        }
    }
}
