<?php

namespace Tests\Feature;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Filament\Pages\McpTokens;
use App\Mcp\Prompts\DailyBriefingPrompt;
use App\Mcp\Resources\CrmSummaryResource;
use App\Mcp\Servers\CrmServer;
use App\Mcp\Tools\AcceptTaskTool;
use App\Mcp\Tools\AddTaskCommentTool;
use App\Mcp\Tools\CreateTaskTool;
use App\Mcp\Tools\DeleteTaskTool;
use App\Mcp\Tools\GetTaskTool;
use App\Mcp\Tools\ListDirectoryTool;
use App\Mcp\Tools\ListNotificationsTool;
use App\Mcp\Tools\ListTasksTool;
use App\Mcp\Tools\ManageTeamTool;
use App\Mcp\Tools\ManageUserTool;
use App\Mcp\Tools\MarkNotificationsReadTool;
use App\Mcp\Tools\UpdateTaskStatusTool;
use App\Mcp\Tools\UpdateTaskTool;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Notifications\TaskAssigned;
use App\Notifications\TaskCommented;
use App\Notifications\TaskStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class McpServerTest extends TestCase
{
    use RefreshDatabase;

    public function test_http_endpoint_requires_sanctum_auth_and_active_user(): void
    {
        $payload = [
            'jsonrpc' => '2.0',
            'id' => '1',
            'method' => 'tools/list',
            'params' => [],
        ];

        $this->postJson('/mcp/crm', $payload)
            ->assertStatus(401);

        $inactive = User::factory()->create(['is_active' => false]);
        $token = $inactive->createToken('mcp')->plainTextToken;

        $this->withToken($token)
            ->postJson('/mcp/crm', $payload)
            ->assertStatus(401)
            ->assertJsonPath('message', 'Учётная запись отключена.');

        $this->assertSame(0, $inactive->tokens()->count());
    }

    public function test_http_endpoint_handles_initialize_tools_list_and_tool_call(): void
    {
        $manager = User::factory()->manager()->create();
        $employee = User::factory()->create();
        $task = Task::factory()->create([
            'title' => 'Проверить MCP интеграцию',
            'creator_id' => $manager->id,
            'assignee_id' => $employee->id,
        ]);

        $token = $employee->createToken('mcp')->plainTextToken;

        $this->withToken($token)
            ->postJson('/mcp/crm', [
                'jsonrpc' => '2.0',
                'id' => 'init-1',
                'method' => 'initialize',
                'params' => [
                    'protocolVersion' => '2025-11-25',
                    'capabilities' => (object) [],
                    'clientInfo' => ['name' => 'phpunit', 'version' => '1.0'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('result.serverInfo.name', 'CRM Tasks MCP Server');

        $this->withToken($token)
            ->postJson('/mcp/crm', [
                'jsonrpc' => '2.0',
                'id' => 'call-1',
                'method' => 'tools/call',
                'params' => [
                    'name' => 'get-task',
                    'arguments' => ['task_id' => $task->id],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.task.id', $task->id)
            ->assertJsonPath('result.structuredContent.task.title', 'Проверить MCP интеграцию');
    }

    public function test_server_exposes_all_registered_primitives_and_rejects_unauthenticated_calls(): void
    {
        CrmServer::tools()->assertRegistered([
            ListTasksTool::class,
            GetTaskTool::class,
            CreateTaskTool::class,
            UpdateTaskTool::class,
            DeleteTaskTool::class,
            AcceptTaskTool::class,
            UpdateTaskStatusTool::class,
            AddTaskCommentTool::class,
            ListNotificationsTool::class,
            MarkNotificationsReadTool::class,
            ListDirectoryTool::class,
            ManageTeamTool::class,
            ManageUserTool::class,
        ]);

        CrmServer::resources()->assertRegistered([CrmSummaryResource::class]);
        CrmServer::prompts()->assertRegistered([DailyBriefingPrompt::class]);

        config(['crm.mcp_user_email' => null]);

        CrmServer::tool(ListTasksTool::class)
            ->assertHasErrors(['Требуется авторизация']);
    }

    public function test_employee_visibility_and_workflow_tools(): void
    {
        Notification::fake();

        $manager = User::factory()->manager()->create();
        $team = Team::factory()->create(['lead_id' => $manager->id]);
        $ivan = User::factory()->create(['name' => 'Иван', 'manager_id' => $manager->id]);
        $other = User::factory()->create(['name' => 'Другой']);
        $team->members()->attach($ivan);

        $mine = Task::factory()->create([
            'title' => 'Личная задача Ивана',
            'creator_id' => $manager->id,
            'assignee_id' => $ivan->id,
            'team_id' => $team->id,
        ]);
        $shared = Task::factory()->create([
            'title' => 'Общая задача команды',
            'creator_id' => $manager->id,
            'assignee_id' => null,
            'team_id' => $team->id,
        ]);
        $foreign = Task::factory()->create([
            'title' => 'Чужая задача',
            'creator_id' => $manager->id,
            'assignee_id' => $other->id,
        ]);

        // Full team mode: list shows all active workspace tasks
        CrmServer::actingAs($ivan)
            ->tool(ListTasksTool::class, ['scope' => 'all'])
            ->assertOk()
            ->assertStructuredContentCount(3, 'tasks')
            ->assertSee('Чужая задача');

        // Direct get on teammate's task is allowed
        CrmServer::actingAs($ivan)
            ->tool(GetTaskTool::class, ['task_id' => $foreign->id])
            ->assertOk()
            ->assertStructuredContentPath('task.id', $foreign->id);

        // Employee can create tasks in full team mode
        CrmServer::actingAs($ivan)
            ->tool(CreateTaskTool::class, [
                'title' => 'Новая задача от сотрудника',
                'assignee_id' => $ivan->id,
                'priority' => TaskPriority::High->value,
                'due_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertOk()
            ->assertStructuredContentPath('task.title', 'Новая задача от сотрудника');

        // Employee cannot delete a task created by someone else
        CrmServer::actingAs($ivan)
            ->tool(DeleteTaskTool::class, ['task_id' => $foreign->id])
            ->assertHasErrors(['Недостаточно прав']);

        // Accept shared task via TaskWorkflow
        CrmServer::actingAs($ivan)
            ->tool(AcceptTaskTool::class, ['task_id' => $shared->id])
            ->assertOk()
            ->assertStructuredContentPath('task.assignee.id', $ivan->id)
            ->assertStructuredContentPath('task.status', TaskStatus::InProgress->value);

        Notification::assertSentTo($manager, TaskStatusChanged::class);

        // Employee can move task to on_review, cancel, and comment
        CrmServer::actingAs($ivan)
            ->tool(UpdateTaskStatusTool::class, [
                'task_id' => $mine->id,
                'status' => TaskStatus::OnReview->value,
            ])
            ->assertOk()
            ->assertStructuredContentPath('task.status', TaskStatus::OnReview->value);

        CrmServer::actingAs($ivan)
            ->tool(AddTaskCommentTool::class, [
                'task_id' => $mine->id,
                'body' => 'Готово к проверке!',
            ])
            ->assertOk()
            ->assertStructuredContentPath('comment.body', 'Готово к проверке!');

        Notification::assertSentTo($manager, TaskCommented::class);

        // Employee directory shows teams and active users for task assignment
        CrmServer::actingAs($ivan)
            ->tool(ListDirectoryTool::class)
            ->assertOk()
            ->assertStructuredContentCount(1, 'teams')
            ->assertStructuredContentCount(3, 'users');
    }

    public function test_manager_can_create_update_delete_tasks_and_manage_notifications(): void
    {
        Notification::fake();

        $manager = User::factory()->manager()->create();
        $employee = User::factory()->create(['manager_id' => $manager->id]);
        $team = Team::factory()->create(['lead_id' => $manager->id]);
        $team->members()->attach($employee);

        $create = CrmServer::actingAs($manager)
            ->tool(CreateTaskTool::class, [
                'title' => 'Подготовить отчёт',
                'description' => 'Сводка за неделю',
                'assignee_id' => $employee->id,
                'team_id' => $team->id,
                'priority' => TaskPriority::Urgent->value,
                'due_at' => now()->addDays(2)->toIso8601String(),
            ])
            ->assertOk()
            ->assertStructuredContentPath('task.title', 'Подготовить отчёт')
            ->assertStructuredContentPath('task.priority', TaskPriority::Urgent->value);

        $taskId = Task::query()->where('title', 'Подготовить отчёт')->value('id');
        $this->assertNotNull($taskId);

        Notification::assertSentTo($employee, TaskAssigned::class);

        // Update task
        CrmServer::actingAs($manager)
            ->tool(UpdateTaskTool::class, [
                'task_id' => $taskId,
                'title' => 'Подготовить финальный отчёт',
                'status' => TaskStatus::InProgress->value,
            ])
            ->assertOk()
            ->assertStructuredContentPath('task.title', 'Подготовить финальный отчёт')
            ->assertStructuredContentPath('task.status', TaskStatus::InProgress->value);

        // Manager can see users & teams in directory
        CrmServer::actingAs($manager)
            ->tool(ListDirectoryTool::class)
            ->assertOk()
            ->assertStructuredContentCount(1, 'teams')
            ->assertStructuredContentCount(2, 'users');

        // Delete task
        CrmServer::actingAs($manager)
            ->tool(DeleteTaskTool::class, ['task_id' => $taskId])
            ->assertOk()
            ->assertStructuredContentPath('deleted', true);

        $this->assertSoftDeleted('tasks', ['id' => $taskId]);

        // Manager cannot call admin-only tools
        CrmServer::actingAs($manager)
            ->tool(ManageTeamTool::class, ['action' => 'create', 'name' => 'Новая'])
            ->assertHasErrors(['только администратор']);
    }

    public function test_notifications_tools_list_and_mark_read(): void
    {
        $manager = User::factory()->manager()->create();
        $employee = User::factory()->create();
        $task = Task::factory()->create([
            'creator_id' => $manager->id,
            'assignee_id' => $employee->id,
        ]);

        // TaskObserver already created a database notification for $employee on Task::create
        CrmServer::actingAs($employee)
            ->tool(ListNotificationsTool::class, ['unread_only' => true])
            ->assertOk()
            ->assertStructuredContentPath('unread_count', 1)
            ->assertStructuredContentCount(1, 'notifications');

        CrmServer::actingAs($employee)
            ->tool(MarkNotificationsReadTool::class, ['all' => true])
            ->assertOk()
            ->assertStructuredContentPath('marked_count', 1)
            ->assertStructuredContentPath('unread_count', 0);

        $this->assertSame(0, $employee->unreadNotifications()->count());
        $this->assertNotNull($task->id);
    }

    public function test_admin_can_manage_teams_and_users_with_token_revocation(): void
    {
        $admin = User::factory()->admin()->create();
        $lead = User::factory()->manager()->create();
        $employee = User::factory()->create();
        $employee->createToken('mobile');
        $this->assertSame(1, $employee->tokens()->count());

        CrmServer::actingAs($admin)
            ->tool(ManageTeamTool::class, [
                'action' => 'create',
                'name' => 'Команда MCP',
                'lead_id' => $lead->id,
                'member_ids' => [$employee->id],
            ])
            ->assertOk()
            ->assertStructuredContentPath('team.name', 'Команда MCP')
            ->assertStructuredContentPath('team.lead.id', $lead->id);

        $team = Team::query()->where('name', 'Команда MCP')->firstOrFail();
        $this->assertTrue($team->members()->whereKey($employee->id)->exists());

        // Cannot self-deactivate
        CrmServer::actingAs($admin)
            ->tool(ManageUserTool::class, [
                'user_id' => $admin->id,
                'is_active' => false,
            ])
            ->assertHasErrors(['собственный аккаунт']);

        // Deactivating employee immediately revokes their tokens
        CrmServer::actingAs($admin)
            ->tool(ManageUserTool::class, [
                'user_id' => $employee->id,
                'role' => UserRole::Manager->value,
                'position' => 'Тимлид',
                'is_active' => false,
            ])
            ->assertOk()
            ->assertStructuredContentPath('user.role', UserRole::Manager->value)
            ->assertStructuredContentPath('user.is_active', false);

        $this->assertSame(0, $employee->fresh()->tokens()->count());
    }

    public function test_summary_resource_and_daily_briefing_prompt(): void
    {
        $manager = User::factory()->manager()->create();
        $employee = User::factory()->create();

        Task::factory()->create([
            'title' => 'Просроченный релиз',
            'creator_id' => $manager->id,
            'assignee_id' => $employee->id,
            'due_at' => now()->subDay(),
        ]);

        CrmServer::actingAs($employee)
            ->resource(CrmSummaryResource::class)
            ->assertOk()
            ->assertSee(['Просроченный релиз', '"overdue":1', '"total_visible":1']);

        CrmServer::actingAs($employee)
            ->prompt(DailyBriefingPrompt::class, ['focus' => 'overdue'])
            ->assertOk()
            ->assertSee('просроченных задачах');
    }

    public function test_mcp_tokens_api_requires_password_issues_working_token_and_revokes_safely(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass']);
        $other = User::factory()->create();

        $sessionToken = $user->createToken('flutter', ['*']);
        $otherMcpToken = $other->createToken('mcp:OtherClient', ['mcp']);

        // Wrong password is rejected
        $this->withToken($sessionToken->plainTextToken)
            ->postJson('/api/mcp-tokens', [
                'name' => 'Claude Desktop',
                'password' => 'wrong-pass',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        // Correct password mints MCP token and returns ready JSON snippet
        $created = $this->withToken($sessionToken->plainTextToken)
            ->postJson('/api/mcp-tokens', [
                'name' => 'Claude Desktop',
                'password' => 'secret-pass',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Claude Desktop')
            ->assertJsonPath('config.mcpServers.crm.url', url('/mcp/crm'));

        $mcpPlainToken = $created->json('token');
        $mcpTokenId = $created->json('data.id');
        $this->assertNotEmpty($mcpPlainToken);

        // Issued MCP token authenticates POST /mcp/crm
        $this->withToken($mcpPlainToken)
            ->postJson('/mcp/crm', [
                'jsonrpc' => '2.0',
                'id' => '1',
                'method' => 'tools/list',
                'params' => [],
            ])
            ->assertOk()
            ->assertJsonCount(13, 'result.tools');

        // Listing returns only MCP tokens, never the flutter session token
        $this->withToken($sessionToken->plainTextToken)
            ->getJson('/api/mcp-tokens')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Claude Desktop');

        // Cannot revoke another user's token or own non-MCP session token
        $this->withToken($sessionToken->plainTextToken)
            ->deleteJson("/api/mcp-tokens/{$otherMcpToken->accessToken->id}")
            ->assertStatus(404);

        $this->withToken($sessionToken->plainTextToken)
            ->deleteJson("/api/mcp-tokens/{$sessionToken->accessToken->id}")
            ->assertStatus(404);

        // Revoking MCP token deletes it without invalidating the flutter session
        $this->withToken($sessionToken->plainTextToken)
            ->deleteJson("/api/mcp-tokens/{$mcpTokenId}")
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $mcpTokenId]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $sessionToken->accessToken->id]);
    }

    public function test_filament_mcp_tokens_page_is_accessible_to_managers_and_admins(): void
    {
        $manager = User::factory()->manager()->create();
        $manager->createToken('mcp:Claude Desktop', ['mcp'], now()->addDays(90));

        $this->actingAs($manager)
            ->get('/admin/mcp-tokens')
            ->assertOk()
            ->assertSee('MCP-токены для ИИ-агентов')
            ->assertSee('Claude Desktop')
            ->assertSee('/mcp/crm');

        // Creating a token generates both JSON and Codex TOML + 1-line install snippets
        $component = Livewire::actingAs($manager)
            ->test(McpTokens::class)
            ->callAction('createToken', data: [
                'name' => 'Codex App',
                'password' => 'password',
            ])
            ->assertHasNoActionErrors();

        $instance = $component->instance();
        $this->assertNotNull($instance->plainTextToken);
        $this->assertStringContainsString('[mcp_servers.crm]', (string) $instance->getCodexToml());
        $this->assertStringContainsString('http_headers = { Authorization = "Bearer '.$instance->plainTextToken.'" }', (string) $instance->getCodexToml());
        $this->assertStringContainsString('python3 -c', (string) $instance->getCodexMacCommand());
        $this->assertStringContainsString('powershell -NoProfile', (string) $instance->getCodexWindowsCommand());
    }
}
