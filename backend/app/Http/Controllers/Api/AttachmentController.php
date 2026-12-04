<?php

namespace App\Http\Controllers\Api;

use App\Enums\AttachmentKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\AttachmentResource;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Services\TaskAttachmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function store(Request $request, Task $task, TaskAttachmentService $files): JsonResponse
    {
        $this->authorize('attach', $task);
        $data = $request->validate([
            'kind' => ['nullable', Rule::enum(AttachmentKind::class)],
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['file', 'max:'.config('crm.max_upload_kb')],
        ]);

        // Only people managing the task may add to its brief; executors add results.
        $kind = $request->user()->can('update', $task)
            ? (AttachmentKind::tryFrom($data['kind'] ?? '') ?? AttachmentKind::Result)
            : AttachmentKind::Result;

        $stored = DB::transaction(fn () => collect($request->file('files'))
            ->map(fn ($file) => $files->store($task, $file, $request->user(), $kind)->load('user')));

        return AttachmentResource::collection($stored)->response()->setStatusCode(201);
    }

    public function download(TaskAttachment $attachment): StreamedResponse
    {
        abort_if($attachment->task === null, 404);
        $this->authorize('view', $attachment->task);

        return $this->stream($attachment);
    }

    /** Signature was issued to a user allowed to see the task; it is the authorization. */
    public function signed(TaskAttachment $attachment): StreamedResponse
    {
        abort_if($attachment->task === null, 404);

        return $this->stream($attachment);
    }

    private function stream(TaskAttachment $attachment): StreamedResponse
    {
        $inline = $attachment->isImage();

        return Storage::disk($attachment->disk)->response(
            $attachment->path,
            $attachment->original_name,
            [
                'Content-Type' => $inline ? $attachment->mime_type : 'application/octet-stream',
                // User uploads are served from the app origin: never let them run as a page.
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
                'Cache-Control' => 'private, no-store',
            ],
            $inline ? 'inline' : 'attachment',
        );
    }

    public function destroy(Request $request, TaskAttachment $attachment): JsonResponse
    {
        abort_if($attachment->task === null, 404);
        $this->authorize('deleteAttachment', [$attachment->task, $attachment]);
        $attachment->delete();

        return response()->json(['message' => 'ok']);
    }
}
