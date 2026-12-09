<?php

namespace App\Mcp\Tools;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Mcp\Concerns\InteractsWithCrmUser;
use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-tasks')]
#[Description('List CRM tasks visible to the authenticated user with optional filtering by scope, status, priority, overdue flag, and title search.')]
#[IsReadOnly]
class ListTasksTool extends Tool
{
    use InteractsWithCrmUser;

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $this->resolveUser($request);
        if ($user === null) {
            return Response::error('Требуется авторизация (Bearer-токен или MCP_USER_EMAIL).');
        }

        try {
            $filters = $request->validate([
                'scope' => ['nullable', Rule::in(['all', 'mine', 'shared', 'created'])],
                'status' => ['nullable', Rule::enum(TaskStatus::class)],
                'priority' => ['nullable', Rule::enum(TaskPriority::class)],
                'overdue' => ['nullable', 'boolean'],
                'search' => ['nullable', 'string', 'max:100'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'page' => ['nullable', 'integer', 'min:1'],
            ]);
        } catch (ValidationException $e) {
            return Response::error($e->getMessage());
        }

        $scope = $filters['scope'] ?? 'all';
        $perPage = (int) ($filters['per_page'] ?? 20);
        $page = (int) ($filters['page'] ?? 1);

        $paginator = Task::query()
            ->visibleTo($user)
            ->with(['assignee', 'creator', 'team'])
            ->withCount(['attachments', 'comments'])
            ->when($scope === 'mine', fn ($q) => $q->where('assignee_id', $user->id))
            ->when($scope === 'shared', fn ($q) => $q->shared())
            ->when($scope === 'created', fn ($q) => $q->where('creator_id', $user->id))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['priority'] ?? null, fn ($q, $p) => $q->where('priority', $p))
            ->when((bool) ($filters['overdue'] ?? false), fn ($q) => $q->open()->whereNotNull('due_at')->where('due_at', '<', now()))
            ->when($filters['search'] ?? null, function ($q, $s) {
                $pattern = '%'.addcslashes($s, '%_\\').'%';
                if ($q->getConnection()->getDriverName() === 'sqlite') {
                    $q->whereRaw("title like ? escape '\\'", [$pattern]);
                } else {
                    $q->whereLike('title', $pattern, caseSensitive: false);
                }
            })
            ->orderByRaw("case when status in ('done', 'cancelled') then 1 else 0 end")
            ->orderBy('due_at')
            ->paginate($perPage, ['*'], 'page', $page);

        return Response::structured([
            'tasks' => collect($paginator->items())
                ->map(fn (Task $task) => $this->formatTask($task, $user))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'scope' => $schema->string()
                ->enum(['all', 'mine', 'shared', 'created'])
                ->description('Task visibility slice: all (default), mine (assigned to me), shared (unassigned team tasks), created (authored by me).'),
            'status' => $schema->string()
                ->enum(array_map(fn (TaskStatus $s) => $s->value, TaskStatus::cases()))
                ->description('Filter by status: new, in_progress, on_review, done, cancelled.'),
            'priority' => $schema->string()
                ->enum(array_map(fn (TaskPriority $p) => $p->value, TaskPriority::cases()))
                ->description('Filter by priority: low, medium, high, urgent.'),
            'overdue' => $schema->boolean()
                ->description('When true, return only open tasks whose due_at is in the past.'),
            'search' => $schema->string()
                ->description('Case-insensitive substring search in task titles.'),
            'per_page' => $schema->integer()
                ->min(1)
                ->max(100)
                ->description('Items per page (1-100, default 20).'),
            'page' => $schema->integer()
                ->min(1)
                ->description('Page number (default 1).'),
        ];
    }
}
