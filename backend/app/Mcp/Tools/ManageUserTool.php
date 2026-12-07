<?php

namespace App\Mcp\Tools;

use App\Enums\UserRole;
use App\Mcp\Concerns\InteractsWithCrmUser;
use App\Models\User;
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

#[Name('manage-user')]
#[Description('Admins only: update an employee role, position, manager, or active status. Deactivating a user immediately revokes their API and device tokens.')]
#[IsIdempotent]
class ManageUserTool extends Tool
{
    use InteractsWithCrmUser;

    public function handle(Request $request): Response|ResponseFactory
    {
        $actor = $this->resolveUser($request);
        if ($actor === null) {
            return Response::error('Требуется авторизация (Bearer-токен или MCP_USER_EMAIL).');
        }

        if (! $actor->isAdmin()) {
            return Response::error('Недостаточно прав: управлять сотрудниками может только администратор.');
        }

        try {
            $data = $request->validate([
                'user_id' => ['required', 'integer', 'min:1'],
                'role' => ['sometimes', Rule::enum(UserRole::class)],
                'position' => ['sometimes', 'nullable', 'string', 'max:255'],
                'manager_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')],
                'is_active' => ['sometimes', 'boolean'],
            ]);
        } catch (ValidationException $e) {
            return Response::error($e->getMessage());
        }

        $target = User::query()->find($data['user_id']);
        if (! $target instanceof User) {
            return Response::error('Сотрудник не найден.');
        }

        if (array_key_exists('is_active', $data) && ! $data['is_active'] && $target->id === $actor->id) {
            return Response::error('Нельзя деактивировать собственный аккаунт.');
        }

        if (array_key_exists('manager_id', $data) && (int) $data['manager_id'] === $target->id) {
            return Response::error('Сотрудник не может быть руководителем сам себе.');
        }

        $updates = array_intersect_key($data, array_flip(['role', 'position', 'manager_id', 'is_active']));
        if ($updates !== []) {
            $target->update($updates);
        }

        $target->refresh()->load('teams');

        return Response::structured([
            'user' => [
                'id' => $target->id,
                'name' => $target->name,
                'email' => $target->email,
                'role' => $target->role->value,
                'role_label' => $target->role->getLabel(),
                'position' => $target->position,
                'manager_id' => $target->manager_id,
                'is_active' => $target->is_active,
                'team_ids' => $target->teams->pluck('id')->values()->all(),
            ],
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'user_id' => $schema->integer()
                ->min(1)
                ->required()
                ->description('Numeric ID of the employee to update.'),
            'role' => $schema->string()
                ->enum(array_map(fn (UserRole $r) => $r->value, UserRole::cases()))
                ->description('New role: employee, manager, admin.'),
            'position' => $schema->string()
                ->description('Job title / position.'),
            'manager_id' => $schema->integer()
                ->min(1)
                ->description('User ID of the direct manager.'),
            'is_active' => $schema->boolean()
                ->description('Set false to deactivate the employee and immediately revoke all tokens.'),
        ];
    }
}
