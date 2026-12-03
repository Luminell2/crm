<?php

namespace App\Filament\Resources\Tasks\Concerns;

use App\Enums\AttachmentKind;
use App\Models\Task;
use App\Services\TaskAttachmentService;

/**
 * The task form's FileUpload stores files on the attachments disk; these
 * helpers turn them into TaskAttachment rows instead of task columns.
 */
trait RegistersUploadedAttachments
{
    /** @return array{0: array, 1: array<string, string>} [task data, path => original name] */
    protected function pullUploads(array $data): array
    {
        $paths = array_values(array_filter((array) ($data['new_attachments'] ?? [])));
        $names = (array) ($data['new_attachment_names'] ?? []);
        unset($data['new_attachments'], $data['new_attachment_names']);

        $uploads = [];
        foreach ($paths as $path) {
            $uploads[$path] = $names[$path] ?? basename($path);
        }

        return [$data, $uploads];
    }

    /** @param  array<string, string>  $uploads */
    protected function registerUploads(Task $task, array $uploads): void
    {
        $service = app(TaskAttachmentService::class);

        foreach ($uploads as $path => $name) {
            $service->register($task, $path, $name, auth()->user(), AttachmentKind::Attachment);
        }
    }
}
