<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\InteractsWithCrmUser;
use App\Models\Task;
use App\Services\TaskWorkflow;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('accept-task')]
#[Description('Accept a shared team task (or own assigned task) into work. Uses row-level locking to prevent race conditions and notifies the task creator.')]
#[IsIdempotent]
class AcceptTaskTool extends Tool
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
            ]);
        } catch (ValidationException $e) {
            return Response::error($e->getMessage());
        }

        $task = Task::query()->find($data['task_id']);
        if (! $task instanceof Task) {
            return Response::error('Задача не найдена.');
        }

        if (! $user->can('accept', $task)) {
            return Response::error('Недостаточно прав или задачу нельзя принять в работу.');
        }

        try {
            $accepted = $workflow->accept($task, $user);
        } catch (ValidationException $e) {
            return Response::error($e->getMessage());
        }

        $accepted = $accepted->fresh()->load(['assignee', 'creator', 'team', 'attachments.user', 'comments.user']);

        return Response::structured([
            'task' => $this->formatTask($accepted, $user, withDetails: true),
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
                ->description('Numeric ID of the task to accept.'),
        ];
    }
}
