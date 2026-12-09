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
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update-task')]
#[Description('Update an existing CRM task (admins, task creator, assignee manager, or team lead). Only supplied fields are changed.')]
#[IsIdempotent]
class UpdateTaskTool extends Tool
{
    use InteractsWithCrmUser;

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $this->resolveUser($request);
        if ($user === null) {
            return Response::error('Требуется авторизация (Bearer-токен или MCP_USER_EMAIL).');
        }

        $input = $request->all();
        if (is_string($input['due_at'] ?? null) && $input['due_at'] !== '') {
            try {
                $input['due_at'] = Carbon::parse($input['due_at'])
                    ->setTimezone(config('app.timezone'))
                    ->format('Y-m-d H:i:s');
            } catch (InvalidFormatException) {
                // Leave as-is so the "date" rule reports it.
            }
        }

        try {
            $data = Validator::validate($input, [
                'task_id' => ['required', 'integer', 'min:1'],
                'title' => ['sometimes', 'string', 'max:255'],
                'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
                'assignee_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
                'team_id' => ['sometimes', 'nullable', 'integer', 'exists:teams,id'],
                'priority' => ['sometimes', Rule::enum(TaskPriority::class)],
                'status' => ['sometimes', Rule::enum(TaskStatus::class)],
                'due_at' => ['sometimes', 'nullable', 'date'],
                'relevant_until' => ['sometimes', 'nullable', 'date'],
            ]);
        } catch (ValidationException $e) {
            return Response::error($e->getMessage());
        }

        $task = Task::query()->find($data['task_id']);
        if (! $task instanceof Task) {
            return Response::error('Задача не найдена.');
        }

        if (! $user->can('update', $task)) {
            return Response::error('Недостаточно прав для редактирования этой задачи.');
        }

        $assignee = array_key_exists('assignee_id', $data) ? $data['assignee_id'] : $task->assignee_id;
        $team = array_key_exists('team_id', $data) ? $data['team_id'] : $task->team_id;

        if (blank($assignee) && blank($team)) {
            return Response::error('Укажите ответственного сотрудника или команду для общей задачи.');
        }

        unset($data['task_id']);
        $task->update($data);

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
            'task_id' => $schema->integer()
                ->min(1)
                ->required()
                ->description('Numeric ID of the task to update.'),
            'title' => $schema->string()
                ->description('New task title (max 255 chars).'),
            'description' => $schema->string()
                ->description('New task description.'),
            'assignee_id' => $schema->integer()
                ->min(1)
                ->description('New active assignee user ID.'),
            'team_id' => $schema->integer()
                ->min(1)
                ->description('New team ID.'),
            'priority' => $schema->string()
                ->enum(array_map(fn (TaskPriority $p) => $p->value, TaskPriority::cases()))
                ->description('New priority: low, medium, high, urgent.'),
            'status' => $schema->string()
                ->enum(array_map(fn (TaskStatus $s) => $s->value, TaskStatus::cases()))
                ->description('New status: new, in_progress, on_review, done, cancelled.'),
            'due_at' => $schema->string()
                ->description('New due date/time in ISO-8601 format (nullable for backlog tasks).'),
            'relevant_until' => $schema->string()
                ->description('Relevance date (YYYY-MM-DD) for backlog tasks.'),
        ];
    }
}
