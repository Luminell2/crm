<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\InteractsWithCrmUser;
use App\Models\Team;
use App\Models\User;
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

#[Name('list-directory')]
#[Description('List teams and employees available to the authenticated user (employees see their own teams; managers/admins see all teams and active users; admins can also include inactive users).')]
#[IsReadOnly]
class ListDirectoryTool extends Tool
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
                'include_inactive' => ['nullable', 'boolean'],
            ]);
        } catch (ValidationException $e) {
            return Response::error($e->getMessage());
        }

        $teamsQuery = $user->canManageTasks()
            ? Team::query()->with(['lead', 'members'])->orderBy('name')
            : $user->teams()->with(['lead', 'members'])->orderBy('name');

        $teams = $teamsQuery->get()->map(fn (Team $team) => [
            'id' => $team->id,
            'name' => $team->name,
            'lead' => $team->lead ? ['id' => $team->lead->id, 'name' => $team->lead->name] : null,
            'member_ids' => $team->members->pluck('id')->values()->all(),
        ])->values()->all();

        $users = [];
        if ($user->canManageTasks()) {
            $includeInactive = $user->isAdmin() && (bool) ($data['include_inactive'] ?? false);

            $users = User::query()
                ->when(! $includeInactive, fn ($q) => $q->where('is_active', true))
                ->with('teams')
                ->orderBy('name')
                ->get()
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->role->value,
                    'role_label' => $u->role->getLabel(),
                    'position' => $u->position,
                    'manager_id' => $u->manager_id,
                    'is_active' => $u->is_active,
                    'team_ids' => $u->teams->pluck('id')->values()->all(),
                ])
                ->values()
                ->all();
        }

        return Response::structured([
            'current_user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'can_manage_tasks' => $user->canManageTasks(),
            ],
            'teams' => $teams,
            'users' => $users,
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'include_inactive' => $schema->boolean()
                ->description('Admins only: when true, includes deactivated employees in the users list.'),
        ];
    }
}
