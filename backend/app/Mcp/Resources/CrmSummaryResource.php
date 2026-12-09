<?php

namespace App\Mcp\Resources;

use App\Enums\TaskStatus;
use App\Mcp\Concerns\InteractsWithCrmUser;
use App\Models\Task;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\MimeType;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Uri;
use Laravel\Mcp\Server\Resource;

#[Name('crm-summary')]
#[Uri('crm://summary')]
#[MimeType('application/json')]
#[Description('Live summary of CRM tasks visible to the authenticated user: counts by status, overdue tasks, shared pool size, unread notifications, and next 5 deadlines.')]
class CrmSummaryResource extends Resource
{
    use InteractsWithCrmUser;

    public function handle(Request $request): Response
    {
        $user = $this->resolveUser($request);
        if ($user === null) {
            return Response::error('Требуется авторизация (Bearer-токен или MCP_USER_EMAIL).');
        }

        $visible = Task::query()->visibleTo($user);

        $byStatus = [];
        foreach (TaskStatus::cases() as $status) {
            $byStatus[$status->value] = (clone $visible)->where('status', $status)->count();
        }

        $upcoming = (clone $visible)
            ->open()
            ->with(['assignee', 'creator', 'team'])
            ->orderBy('due_at')
            ->limit(5)
            ->get()
            ->map(fn (Task $task) => $this->formatTask($task, $user))
            ->values()
            ->all();

        return Response::json([
            'generated_at' => now()->toIso8601String(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->role->value,
            ],
            'counts' => [
                'total_visible' => (clone $visible)->count(),
                'open' => (clone $visible)->open()->count(),
                'overdue' => (clone $visible)->open()->whereNotNull('due_at')->where('due_at', '<', now())->count(),
                'mine_open' => (clone $visible)->open()->where('assignee_id', $user->id)->count(),
                'shared_open' => (clone $visible)->open()->shared()->count(),
                'unread_notifications' => $user->unreadNotifications()->count(),
                'by_status' => $byStatus,
            ],
            'next_deadlines' => $upcoming,
        ]);
    }
}
