<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\InteractsWithCrmUser;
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

#[Name('mark-notifications-read')]
#[Description('Mark either a single notification (by notification_id) or all unread notifications (all=true) as read for the authenticated user.')]
#[IsIdempotent]
class MarkNotificationsReadTool extends Tool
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
                'notification_id' => ['nullable', 'string'],
                'all' => ['nullable', 'boolean'],
            ]);
        } catch (ValidationException $e) {
            return Response::error($e->getMessage());
        }

        if (! empty($data['all'])) {
            $updated = $user->unreadNotifications()->update(['read_at' => now()]);

            return Response::structured([
                'marked_count' => $updated,
                'unread_count' => 0,
            ]);
        }

        if (empty($data['notification_id'])) {
            return Response::error('Укажите notification_id или передайте all=true.');
        }

        $notification = $user->notifications()->whereKey($data['notification_id'])->first();
        if ($notification === null) {
            return Response::error('Уведомление не найдено.');
        }

        $notification->markAsRead();

        return Response::structured([
            'marked_count' => 1,
            'notification_id' => $notification->id,
            'unread_count' => $user->unreadNotifications()->count(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'notification_id' => $schema->string()
                ->description('UUID of a specific notification to mark as read.'),
            'all' => $schema->boolean()
                ->description('When true, marks all unread notifications as read.'),
        ];
    }
}
