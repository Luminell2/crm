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
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete-task')]
#[Description('Soft-delete a CRM task (admins, task creator, assignee manager, or team lead).')]
#[IsDestructive]
class DeleteTaskTool extends Tool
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

        $task = Task::query()->find($data['task_id']);
        if (! $task instanceof Task) {
            return Response::error('Задача не найдена.');
        }

        if (! $user->can('delete', $task)) {
            return Response::error('Недостаточно прав для удаления этой задачи.');
        }

        $task->delete();

        return Response::structured([
            'deleted' => true,
            'task_id' => $task->id,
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
                ->description('Numeric ID of the task to delete.'),
        ];
    }
}
