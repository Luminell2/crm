<?php

namespace Tests\Feature;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Filament\Pages\TasksKanban;
use App\Filament\Resources\Tasks\Pages\CreateTask;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Mcp\Servers\CrmServer;
use App\Mcp\Tools\CreateTaskTool;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Services\TaskReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class TaskBacklogTest extends TestCase
{
    use RefreshDatabase;

    public function test_backlog_task_can_be_created_without_deadline_via_api_and_mcp(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $team = Team::factory()->create();

        // API: backlog task with relevant_until and no due_at
        $apiResponse = $this->actingAs($user)
            ->postJson('/api/tasks', [
                'title' => 'Идея в бэклог через API',
                'priority' => TaskPriority::Medium->value,
                'status' => TaskStatus::Backlog->value,
                'team_id' => $team->id,
                'relevant_until' => now()->addDays(14)->toDateString(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'backlog')
            ->assertJsonPath('data.due_at', null)
            ->assertJsonPath('data.is_backlog', true)
            ->assertJsonPath('data.is_overdue', false)
            ->assertJsonPath('data.is_relevance_expired', false);

        $this->assertSame(now()->addDays(14)->toDateString(), $apiResponse->json('data.relevant_until'));

        // MCP: backlog task without due_at
        CrmServer::actingAs($user)
            ->tool(CreateTaskTool::class, [
                'title' => 'Идея в бэклог через MCP',
                'priority' => TaskPriority::Low->value,
                'status' => TaskStatus::Backlog->value,
                'team_id' => $team->id,
                'relevant_until' => now()->addDays(7)->toDateString(),
            ])
            ->assertOk()
            ->assertStructuredContentPath('task.status', 'backlog')
            ->assertStructuredContentPath('task.due_at', null)
            ->assertStructuredContentPath('task.is_backlog', true);
    }

    public function test_backlog_tasks_never_trigger_overdue_or_reminders_and_flag_expired_relevance(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $expiredBacklog = Task::factory()->create([
            'title' => 'Устаревшая идея в бэклоге',
            'creator_id' => $user->id,
            'assignee_id' => $user->id,
            'status' => TaskStatus::Backlog,
            'due_at' => null,
            'relevant_until' => now()->subDays(2)->toDateString(),
        ]);

        $this->assertTrue($expiredBacklog->isBacklog());
        $this->assertFalse($expiredBacklog->isOverdue());
        $this->assertTrue($expiredBacklog->isRelevanceExpired());

        // Reminders ignore backlog tasks completely (fake notifications after task creation)
        Notification::fake();
        $sent = app(TaskReminderService::class)->run();
        $this->assertSame(['day_before' => 0, 'due_today' => 0, 'overdue' => 0], $sent);
        Notification::assertNothingSent();

        // Kanban shows "Бэклог" column and "Проверить актуальность" badge without cancelling the task
        $this->actingAs($user)
            ->get('/admin/tasks-kanban')
            ->assertOk()
            ->assertSee('Бэклог')
            ->assertSee('Устаревшая идея в бэклоге')
            ->assertSee('Проверить актуальность');

        $this->assertSame(TaskStatus::Backlog, $expiredBacklog->fresh()->status);
    }

    public function test_filament_create_list_tab_and_drag_to_backlog(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $team = Team::factory()->create();
        $this->actingAs($user);

        // Create backlog task in Filament without due_at
        Livewire::test(CreateTask::class)
            ->fillForm([
                'title' => 'Задача в бэклог из формы',
                'status' => TaskStatus::Backlog->value,
                'team_id' => $team->id,
                'priority' => TaskPriority::Low->value,
                'relevant_until' => now()->addDays(10)->toDateString(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $backlogTask = Task::where('title', 'Задача в бэклог из формы')->firstOrFail();
        $this->assertSame(TaskStatus::Backlog, $backlogTask->status);
        $this->assertNull($backlogTask->due_at);
        $this->assertSame(now()->addDays(10)->toDateString(), $backlogTask->relevant_until?->toDateString());

        // Active task dragged onto "Бэклог" tab clears due_at and moves to Backlog
        $activeTask = Task::factory()->create([
            'title' => 'Активная задача',
            'creator_id' => $user->id,
            'assignee_id' => $user->id,
            'status' => TaskStatus::New,
            'due_at' => now()->addDays(3),
        ]);

        Livewire::test(ListTasks::class)
            ->call('moveTaskToTab', $activeTask->id, 'backlog');

        $activeTask->refresh();
        $this->assertSame(TaskStatus::Backlog, $activeTask->status);
        $this->assertNull($activeTask->due_at);

        // Backlog tab shows both backlog tasks and displays "Актуально до" even when due_at is null
        Livewire::withQueryParams(['tab' => 'backlog'])
            ->test(ListTasks::class)
            ->assertCanSeeTableRecords([$backlogTask, $activeTask])
            ->assertSee('Актуально до '.now()->addDays(10)->format('d.m.Y'));

        // Kanban can move a backlog task into InProgress
        Livewire::test(TasksKanban::class)
            ->call('moveTask', $backlogTask->id, TaskStatus::InProgress->value);

        $this->assertSame(TaskStatus::InProgress, $backlogTask->fresh()->status);
    }
}
