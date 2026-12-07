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

#[Name('add-task-comment')]
#[Description('Add a comment to a visible CRM task and notify the other participants (creator and assignee).')]
class AddTaskCommentTool extends Tool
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
                'body' => ['required', 'string', 'max:5000'],
            ]);
        } catch (ValidationException $e) {
            return Response::error($e->getMessage());
        }

        $task = Task::query()->find($data['task_id']);
        if (! $task instanceof Task) {
            return Response::error('Задача не найдена.');
        }

        if (! $user->can('comment', $task)) {
            return Response::error('Недостаточно прав для комментирования этой задачи.');
        }

        $comment = $workflow->comment($task, $user, $data['body']);

        return Response::structured([
            'comment' => [
                'id' => $comment->id,
                'task_id' => $task->id,
                'body' => $comment->body,
                'author' => [
                    'id' => $user->id,
                    'name' => $user->name,
                ],
                'created_at' => $comment->created_at?->toIso8601String(),
            ],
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
            'body' => $schema->string()
                ->required()
                ->description('Comment text (max 5000 chars).'),
        ];
    }
}
