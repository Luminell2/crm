<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\InteractsWithCrmUser;
use App\Models\Team;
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

#[Name('manage-team')]
#[Description('Admins only: create a new team or update an existing team name, lead, and members.')]
class ManageTeamTool extends Tool
{
    use InteractsWithCrmUser;

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $this->resolveUser($request);
        if ($user === null) {
            return Response::error('Требуется авторизация (Bearer-токен или MCP_USER_EMAIL).');
        }

        if (! $user->isAdmin()) {
            return Response::error('Недостаточно прав: управлять командами может только администратор.');
        }

        try {
            $data = $request->validate([
                'action' => ['required', Rule::in(['create', 'update'])],
                'team_id' => ['required_if:action,update', 'nullable', 'integer', 'min:1'],
                'name' => ['required_if:action,create', 'sometimes', 'string', 'max:255'],
                'lead_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
                'member_ids' => ['sometimes', 'array'],
                'member_ids.*' => ['integer', Rule::exists('users', 'id')],
            ]);
        } catch (ValidationException $e) {
            return Response::error($e->getMessage());
        }

        if ($data['action'] === 'create') {
            $team = Team::create([
                'name' => $data['name'],
                'lead_id' => $data['lead_id'] ?? null,
            ]);
        } else {
            $team = Team::query()->find($data['team_id']);
            if (! $team instanceof Team) {
                return Response::error('Команда не найдена.');
            }

            $updates = array_intersect_key($data, array_flip(['name', 'lead_id']));
            if ($updates !== []) {
                $team->update($updates);
            }
        }

        if (array_key_exists('member_ids', $data)) {
            $team->members()->sync($data['member_ids']);
        }

        $team->load(['lead', 'members']);

        return Response::structured([
            'team' => [
                'id' => $team->id,
                'name' => $team->name,
                'lead' => $team->lead ? ['id' => $team->lead->id, 'name' => $team->lead->name] : null,
                'members' => $team->members->map(fn ($m) => ['id' => $m->id, 'name' => $m->name])->values()->all(),
            ],
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()
                ->enum(['create', 'update'])
                ->required()
                ->description('Whether to create a new team or update an existing one.'),
            'team_id' => $schema->integer()
                ->min(1)
                ->description('Team ID (required when action=update).'),
            'name' => $schema->string()
                ->description('Team name (required when action=create).'),
            'lead_id' => $schema->integer()
                ->min(1)
                ->description('Active user ID of the team lead.'),
            'member_ids' => $schema->array()
                ->items($schema->integer()->min(1))
                ->description('Full list of user IDs belonging to the team (replaces existing membership when provided).'),
        ];
    }
}
