<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\InteractsWithCrmUser;
use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-task')]
#[Description('Fetch full details of a single CRM task including description, comments, attachment metadata, and the current user permissions.')]
#[IsReadOnly]
class GetTaskTool extends Tool
{
    use InteractsWithCrmUser;

    public function handle(Request $request): Response|ResponseFactory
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

        $task = Task::query()
            ->with(['assignee', 'creator', 'team', 'attachments.user', 'comments.user'])
            ->find($data['task_id']);

        if (! $task instanceof Task) {
            return Response::error('Задача не найдена.');
        }

        if (! $user->can('view', $task)) {
            return Response::error('Недостаточно прав для просмотра этой задачи.');
        }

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
                ->description('Numeric ID of the task.'),
        ];
    }
}
