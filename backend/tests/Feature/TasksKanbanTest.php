<?php

namespace Tests\Feature;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Filament\Pages\TasksKanban;
use App\Filament\Resources\Tasks\Pages\ListTasks;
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
            ->assertSee('Чужая скрытая задача')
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

        // Full team mode: active user can move any visible task on the board
        Livewire::actingAs($manager)
            ->test(TasksKanban::class)
            ->call('moveTask', $foreign->id, TaskStatus::Done->value);

        $this->assertSame(TaskStatus::Done, $foreign->fresh()->status);

        // Overdue & priority filters work
        Livewire::actingAs($manager)
            ->test(TasksKanban::class)
            ->set('scope', 'overdue')
            ->set('priority', TaskPriority::Urgent->value)
            ->assertSee('Общая срочная');
    }

    public function test_list_tasks_supports_dragging_rows_onto_tabs_in_both_directions(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->create();
        $team = Team::factory()->create();

        $task = Task::factory()->create([
            'title' => 'Задача в таблице',
            'creator_id' => $admin->id,
            'assignee_id' => $employee->id,
            'team_id' => $team->id,
            'status' => TaskStatus::New,
            'due_at' => now()->addDays(2),
        ]);

        // List page renders draggable row class & drop script
        $this->actingAs($admin)
            ->get('/admin/tasks')
            ->assertOk()
            ->assertSee("crm-task-id-{$task->id}")
            ->assertSee('moveTaskToTab');

        // Open -> Overdue -> Open -> Review -> Done -> Shared
        $component = Livewire::actingAs($admin)->test(ListTasks::class);

        $component->call('moveTaskToTab', $task->id, 'overdue');
        $this->assertTrue($task->fresh()->isOverdue());

        $component->call('moveTaskToTab', $task->id, 'open');
        $this->assertFalse($task->fresh()->isOverdue());
        $this->assertSame(TaskStatus::New, $task->fresh()->status);

        $component->call('moveTaskToTab', $task->id, 'review');
        $this->assertSame(TaskStatus::OnReview, $task->fresh()->status);

        $component->call('moveTaskToTab', $task->id, 'done');
        $this->assertSame(TaskStatus::Done, $task->fresh()->status);

        // Done -> Open reopens into InProgress
        $component->call('moveTaskToTab', $task->id, 'open');
        $this->assertSame(TaskStatus::InProgress, $task->fresh()->status);

        $component->call('moveTaskToTab', $task->id, 'shared');
        $this->assertNull($task->fresh()->assignee_id);
        $this->assertSame(TaskStatus::InProgress, $task->fresh()->status);
    }

    public function test_kanban_allows_dropping_cards_onto_overdue_shared_mine_and_all_tabs(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->create();
        $team = Team::factory()->create();

        $task = Task::factory()->create([
            'title' => 'Канбан бакеты',
            'creator_id' => $admin->id,
            'assignee_id' => $employee->id,
            'team_id' => $team->id,
            'status' => TaskStatus::New,
            'due_at' => now()->addDays(2),
        ]);

        $kanban = Livewire::actingAs($admin)->test(TasksKanban::class);

        $kanban->call('moveTaskToBucket', $task->id, 'overdue');
        $this->assertTrue($task->fresh()->isOverdue());

        $kanban->call('moveTaskToBucket', $task->id, 'all');
        $this->assertFalse($task->fresh()->isOverdue());

        $kanban->call('moveTaskToBucket', $task->id, 'shared');
        $this->assertNull($task->fresh()->assignee_id);

        $kanban->call('moveTaskToBucket', $task->id, 'mine');
        $this->assertSame($admin->id, $task->fresh()->assignee_id);
    }

    public function test_employee_kanban_shows_create_button_and_allows_full_team_workflow(): void
    {
        $manager = User::factory()->manager()->create();
        $employee = User::factory()->create();
        $team = Team::factory()->create(['lead_id' => $manager->id]);
        $team->members()->attach($employee);

        $sharedTask = Task::factory()->create([
            'title' => 'Общая задача команды',
            'creator_id' => $manager->id,
            'assignee_id' => null,
            'team_id' => $team->id,
            'status' => TaskStatus::New,
            'due_at' => now()->addDays(2),
        ]);

        $kanban = Livewire::actingAs($employee)
            ->test(TasksKanban::class)
            ->assertActionVisible('createTask');

        $this->assertTrue($kanban->instance()->canMove($sharedTask));

        // Dragging shared task onto "Мои" accepts it into InProgress.
        $kanban->call('moveTaskToBucket', $sharedTask->id, 'mine');
        $sharedTask->refresh();
        $this->assertSame($employee->id, $sharedTask->assignee_id);
        $this->assertSame(TaskStatus::InProgress, $sharedTask->status);

        // Full team mode: employee can move tasks to any status including OnReview and Cancelled.
        $kanban->call('moveTask', $sharedTask->id, TaskStatus::OnReview->value);
        $this->assertSame(TaskStatus::OnReview, $sharedTask->fresh()->status);

        $kanban->call('moveTask', $sharedTask->id, TaskStatus::Cancelled->value);
        $this->assertSame(TaskStatus::Cancelled, $sharedTask->fresh()->status);
    }

    public function test_on_review_tasks_with_past_deadline_are_not_marked_overdue_on_kanban_or_list(): void
    {
        $manager = User::factory()->manager()->create();
        $employee = User::factory()->create();

        $reviewTask = Task::factory()->create([
            'title' => 'Задача на проверке с прошлым сроком',
            'creator_id' => $manager->id,
            'assignee_id' => $employee->id,
            'status' => TaskStatus::OnReview,
            'due_at' => now()->subDays(2),
        ]);

        $this->assertFalse($reviewTask->isOverdue());

        $kanban = Livewire::actingAs($manager)->test(TasksKanban::class);
        $this->assertSame(0, $kanban->instance()->getOverdueCount());
        $kanban->assertSee('Задача на проверке с прошлым сроком')
            ->assertDontSee('Просрочена');

        $kanban->set('scope', 'overdue')
            ->assertDontSee('Задача на проверке с прошлым сроком');

        Livewire::actingAs($manager)
            ->withQueryParams(['tab' => 'overdue'])
            ->test(ListTasks::class)
            ->assertCanNotSeeTableRecords([$reviewTask]);

        // Dragging an OnReview task onto the overdue bucket reopens it into InProgress and marks it overdue.
        $kanban->call('moveTaskToBucket', $reviewTask->id, 'overdue');
        $this->assertSame(TaskStatus::InProgress, $reviewTask->fresh()->status);
        $this->assertTrue($reviewTask->fresh()->isOverdue());
    }
}
