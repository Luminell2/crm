<?php

namespace Tests\Feature;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Filament\Pages\TasksKanban;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Notifications\TaskStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class TasksKanbanTest extends TestCase
{
    use RefreshDatabase;

    public function test_kanban_page_renders_columns_and_respects_task_visibility(): void
    {
        $manager = User::factory()->manager()->create();
        $otherManager = User::factory()->manager()->create();
        $subordinate = User::factory()->create(['manager_id' => $manager->id]);
        $stranger = User::factory()->create();

        Task::factory()->create([
            'title' => 'Видимая задача',
            'creator_id' => $manager->id,
            'assignee_id' => $subordinate->id,
            'status' => TaskStatus::New,
        ]);
        Task::factory()->create([
            'title' => 'Чужая скрытая задача',
            'creator_id' => $otherManager->id,
            'assignee_id' => $stranger->id,
            'status' => TaskStatus::InProgress,
        ]);

        $this->actingAs($manager)
            ->get('/admin/tasks-kanban')
            ->assertOk()
            ->assertSee('Канбан-доска задач')
            ->assertSee('Видимая задача')
            ->assertDontSee('Чужая скрытая задача')
            ->assertSee('Новая')
            ->assertSee('В работе')
            ->assertSee('На проверке')
            ->assertSee('Выполнена')
            ->assertSee('Отменена');
    }

    public function test_kanban_moves_tasks_bidirectionally_between_columns_and_notifies(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        $creator = User::factory()->manager()->create();
        $assignee = User::factory()->create();

        $task = Task::factory()->create([
            'title' => 'Переносимая задача',
            'creator_id' => $creator->id,
            'assignee_id' => $assignee->id,
            'status' => TaskStatus::New,
        ]);

        // Forward: new -> on_review -> done
        Livewire::actingAs($admin)
            ->test(TasksKanban::class)
            ->call('moveTask', $task->id, TaskStatus::OnReview->value)
            ->call('moveTask', $task->id, TaskStatus::Done->value);

        $this->assertSame(TaskStatus::Done, $task->fresh()->status);
        $this->assertNotNull($task->fresh()->completed_at);
        Notification::assertSentTo($creator, TaskStatusChanged::class);

        // Backward: done -> in_progress -> new
        Livewire::actingAs($admin)
            ->test(TasksKanban::class)
            ->call('moveTask', $task->id, TaskStatus::InProgress->value)
            ->call('moveTask', $task->id, TaskStatus::New->value);

        $this->assertSame(TaskStatus::New, $task->fresh()->status);
        $this->assertNull($task->fresh()->completed_at);
    }

    public function test_kanban_enforces_policy_and_filters(): void
    {
        $manager = User::factory()->manager()->create();
        $otherManager = User::factory()->manager()->create();
        $team = Team::factory()->create(['lead_id' => $manager->id]);
        $stranger = User::factory()->create();

        $shared = Task::factory()->create([
            'title' => 'Общая срочная',
            'creator_id' => $manager->id,
            'assignee_id' => null,
            'team_id' => $team->id,
            'priority' => TaskPriority::Urgent,
            'due_at' => now()->subHour(),
        ]);

        $foreign = Task::factory()->create([
            'title' => 'Чужая задача',
            'creator_id' => $otherManager->id,
            'assignee_id' => $stranger->id,
            'status' => TaskStatus::New,
        ]);

        // Manager cannot move a task they cannot see/manage
        Livewire::actingAs($manager)
            ->test(TasksKanban::class)
            ->call('moveTask', $foreign->id, TaskStatus::Done->value);

        $this->assertSame(TaskStatus::New, $foreign->fresh()->status);

        // Overdue & priority filters work
        Livewire::actingAs($manager)
            ->test(TasksKanban::class)
            ->set('scope', 'overdue')
            ->set('priority', TaskPriority::Urgent->value)
            ->assertSee('Общая срочная');
    }
}
