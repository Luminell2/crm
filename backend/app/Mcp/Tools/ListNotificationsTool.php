<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\InteractsWithCrmUser;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-notifications')]
#[Description('List notifications for the authenticated user along with the total unread count.')]
#[IsReadOnly]
class ListNotificationsTool extends Tool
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
                'unread_only' => ['nullable', 'boolean'],
                'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            ]);
        } catch (ValidationException $e) {
            return Response::error($e->getMessage());
        }

        $limit = (int) ($filters['limit'] ?? 30);

        $notifications = $user->notifications()
            ->when((bool) ($filters['unread_only'] ?? false), fn ($q) => $q->whereNull('read_at'))
            ->limit($limit)
            ->get();

        return Response::structured([
            'unread_count' => $user->unreadNotifications()->count(),
            'notifications' => $notifications->map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'kind' => $n->data['kind'] ?? null,
                'title' => $n->data['title'] ?? null,
                'body' => $n->data['body'] ?? null,
                'task_id' => $n->data['task_id'] ?? null,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
            ])->values()->all(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'unread_only' => $schema->boolean()
                ->description('When true, return only unread notifications.'),
            'limit' => $schema->integer()
                ->min(1)
                ->max(50)
                ->description('Maximum notifications to return (1-50, default 30).'),
        ];
    }
}
