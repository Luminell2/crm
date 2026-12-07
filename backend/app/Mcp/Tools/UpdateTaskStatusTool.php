<?php

namespace App\Mcp\Tools;

use App\Enums\TaskStatus;
use App\Mcp\Concerns\InteractsWithCrmUser;
use App\Models\Task;
use App\Services\TaskWorkflow;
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
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update-task-status')]
#[Description('Change the status of a CRM task. Assignees can set in_progress, on_review, or done; managers/admins with update rights can set any status including cancelled.')]
#[IsIdempotent]
class UpdateTaskStatusTool extends Tool
{
    use InteractsWithCrmUser;

    public function handle(Request $request, TaskWorkflow $workflow): Response|ResponseFactory
    {
        $user = $this->resolveUser($request);
        if ($user === null) {
            return Response::error('Требуется авторизация (Bearer-токен или MCP_USER_EMAIL).');
        }

        try {
            $data = $request->validate([
                'task_id' => ['required', 'integer', 'min:1'],
                'status' => ['required', Rule::enum(TaskStatus::class)],
            ]);
        } catch (ValidationException $e) {
            return Response::error($e->getMessage());
        }

        $task = Task::query()->find($data['task_id']);
        if (! $task instanceof Task) {
            return Response::error('Задача не найдена.');
        }

        if (! $user->can('changeStatus', $task)) {
            return Response::error('Недостаточно прав для смены статуса этой задачи.');
        }

        try {
            $updated = $workflow->changeStatus($task, $user, TaskStatus::from($data['status']));
        } catch (ValidationException $e) {
            return Response::error($e->getMessage());
        }

        $updated = $updated->fresh()->load(['assignee', 'creator', 'team', 'attachments.user', 'comments.user']);

        return Response::structured([
            'task' => $this->formatTask($updated, $user, withDetails: true),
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
                ->description('Numeric ID of the task.'),
            'status' => $schema->string()
                ->enum(array_map(fn (TaskStatus $s) => $s->value, TaskStatus::cases()))
                ->required()
                ->description('Target status: new, in_progress, on_review, done, cancelled.'),
        ];
    }
}
