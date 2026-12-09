<?php

namespace App\Mcp\Tools;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Mcp\Concerns\InteractsWithCrmUser;
use App\Models\Task;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('create-task')]
#[Description('Create a new CRM task. Requires either assignee_id (personal task) or team_id (shared team task). Use status="backlog" for tasks without a deadline (optionally with relevant_until date).')]
class CreateTaskTool extends Tool
{
    use InteractsWithCrmUser;

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $this->resolveUser($request);
        if ($user === null) {
            return Response::error('Требуется авторизация (Bearer-токен или MCP_USER_EMAIL).');
        }

        if (! $user->can('create', Task::class)) {
            return Response::error('Недостаточно прав: создавать задачи могут только руководители и администраторы.');
        }

        $input = $request->all();
        if (is_string($input['due_at'] ?? null) && $input['due_at'] !== '') {
            try {
                $input['due_at'] = Carbon::parse($input['due_at'])
                    ->setTimezone(config('app.timezone'))
                    ->format('Y-m-d H:i:s');
            } catch (InvalidFormatException) {
                // Leave as-is so the "date" rule returns a clean error.
            }
        }

        $isBacklog = ($input['status'] ?? null) === TaskStatus::Backlog->value;

        try {
            $data = Validator::validate($input, [
                'title' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:20000'],
                'assignee_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
                'team_id' => ['nullable', 'integer', 'exists:teams,id', Rule::requiredIf(empty($input['assignee_id']))],
                'priority' => ['required', Rule::enum(TaskPriority::class)],
                'status' => ['sometimes', Rule::enum(TaskStatus::class)],
                'due_at' => $isBacklog
                    ? ['nullable', 'date']
                    : ['required', 'date', 'after:now'],
                'relevant_until' => ['nullable', 'date'],
            ], [
                'team_id.required' => 'Укажите ответственного сотрудника или команду для общей задачи.',
                'due_at.after' => 'Срок выполнения должен быть в будущем.',
            ]);
        } catch (ValidationException $e) {
            return Response::error($e->getMessage());
        }

        $task = Task::create([
            ...$data,
            'creator_id' => $user->id,
        ]);

        $task = $task->fresh()->load(['assignee', 'creator', 'team', 'attachments.user', 'comments.user']);

        return Response::structured([
            'task' => $this->formatTask($task, $user, withDetails: true),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()
                ->required()
                ->description('Task title (max 255 chars).'),
            'description' => $schema->string()
                ->description('Detailed task description (optional).'),
            'assignee_id' => $schema->integer()
                ->min(1)
                ->description('Active user ID to assign the task to. Omit to create a shared team task.'),
            'team_id' => $schema->integer()
                ->min(1)
                ->description('Team ID. Required when assignee_id is omitted.'),
            'priority' => $schema->string()
                ->enum(array_map(fn (TaskPriority $p) => $p->value, TaskPriority::cases()))
                ->required()
                ->description('Task priority: low, medium, high, urgent.'),
            'status' => $schema->string()
                ->enum(array_map(fn (TaskStatus $s) => $s->value, TaskStatus::cases()))
                ->description('Initial status: backlog, new (default), in_progress, on_review, done, cancelled.'),
            'due_at' => $schema->string()
                ->description('Due date/time in ISO-8601 format (required and must be in the future unless status is "backlog").'),
            'relevant_until' => $schema->string()
                ->description('Relevance date (YYYY-MM-DD) for backlog tasks instead of a deadline (optional).'),
        ];
    }
}
