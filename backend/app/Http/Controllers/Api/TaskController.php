<?php

namespace App\Http\Controllers\Api;

use App\Enums\AttachmentKind;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Task;
use App\Services\TaskAttachmentService;
use App\Services\TaskWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function __construct(
        private readonly TaskWorkflow $workflow,
        private readonly TaskAttachmentService $files,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'scope' => ['nullable', Rule::in(['all', 'mine', 'shared', 'created'])],
            'status' => ['nullable', Rule::enum(TaskStatus::class)],
            'priority' => ['nullable', Rule::enum(TaskPriority::class)],
            'overdue' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $user = $request->user();

        $tasks = Task::query()
            ->visibleTo($user)
            ->with(['assignee', 'creator', 'team'])
            ->withCount(['attachments', 'comments'])
            ->when(($filters['scope'] ?? 'all') === 'mine', fn ($q) => $q->where('assignee_id', $user->id))
            ->when(($filters['scope'] ?? null) === 'shared', fn ($q) => $q->shared())
            ->when(($filters['scope'] ?? null) === 'created', fn ($q) => $q->where('creator_id', $user->id))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['priority'] ?? null, fn ($q, $p) => $q->where('priority', $p))
            ->when($request->boolean('overdue'), fn ($q) => $q->open()->whereNotNull('due_at')->where('due_at', '<', now()))
            ->when($filters['search'] ?? null, function ($q, $s) {
                $pattern = '%'.addcslashes($s, '%_\\').'%';
                if ($q->getConnection()->getDriverName() === 'sqlite') {
                    $q->whereRaw("title like ? escape '\\'", [$pattern]);
                } else {
                    $q->whereLike('title', $pattern, caseSensitive: false);
                }
            })
            // open tasks first, then nearest deadline
            ->orderByRaw("case when status in ('done', 'cancelled') then 1 else 0 end")
            ->orderBy('due_at')
            ->paginate($filters['per_page'] ?? 20);

        return TaskResource::collection($tasks);
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        $task = DB::transaction(function () use ($request) {
            $task = Task::create([
                ...$request->safe()->except('attachments'),
                'creator_id' => $request->user()->id,
            ]);

            foreach ($request->file('attachments', []) as $file) {
                $this->files->store($task, $file, $request->user(), AttachmentKind::Attachment);
            }

            return $task;
        });

        return $this->detail($task)->response()->setStatusCode(201);
    }

    public function show(Task $task): TaskResource
    {
        $this->authorize('view', $task);

        return $this->detail($task);
    }

    public function update(StoreTaskRequest $request, Task $task): TaskResource
    {
        $task->update($request->safe()->except('attachments'));

        return $this->detail($task);
    }

    public function destroy(Task $task): JsonResponse
    {
        $this->authorize('delete', $task);
        $task->delete();

        return response()->json(['message' => 'ok']);
    }

    public function accept(Request $request, Task $task): TaskResource
    {
        $this->authorize('accept', $task);

        return $this->detail($this->workflow->accept($task, $request->user()));
    }

    public function status(Request $request, Task $task): TaskResource
    {
        $this->authorize('changeStatus', $task);
        $data = $request->validate(['status' => ['required', Rule::enum(TaskStatus::class)]]);

        return $this->detail($this->workflow->changeStatus($task, $request->user(), TaskStatus::from($data['status'])));
    }

    private function detail(Task $task): TaskResource
    {
        return new TaskResource($task->fresh()->load(['assignee', 'creator', 'team', 'attachments.user', 'comments.user']));
    }
}
