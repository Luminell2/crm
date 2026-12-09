<?php

namespace Tests\Feature;

use App\Enums\AttachmentKind;
use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\Pages\CreateTask;
use App\Filament\Resources\Tasks\Pages\EditTask;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Filament\Resources\Tasks\Pages\ViewTask;
use App\Filament\Resources\Tasks\RelationManagers\AttachmentsRelationManager;
use App\Filament\Resources\Tasks\RelationManagers\CommentsRelationManager;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Widgets\TasksNeedingAttention;
use App\Filament\Widgets\TaskStatsOverview;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssigned;
use App\Notifications\TaskCommented;
use App\Notifications\TaskOverdueForManager;
use App\Services\TaskAttachmentService;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Livewire\DatabaseNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('s3');
    }

    public function test_manager_creates_task_with_screenshot_in_panel(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $this->actingAs($m);

        Livewire::test(CreateTask::class)
            ->fillForm([
                'title' => 'Задача из админки',
                'description' => 'Описание',
                'assignee_id' => $alice->id,
                'priority' => 'urgent',
                'due_at' => now()->addDays(2)->format('Y-m-d H:i'),
                'new_attachments' => [UploadedFile::fake()->image('screenshot.png')],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $task = Task::firstOrFail();
        $this->assertSame($m->id, $task->creator_id);
        $this->assertSame('urgent', $task->priority->value);

        $file = $task->attachments()->firstOrFail();
        $this->assertSame(AttachmentKind::Attachment, $file->kind);
        $this->assertSame('screenshot.png', $file->original_name);
        Storage::disk('s3')->assertExists($file->path);

        Notification::assertSentTo($alice, TaskAssigned::class);

        $this->get(route('attachments.download', $file))->assertOk();
    }

    public function test_task_page_dashboard_and_relation_managers_render(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'title' => 'Видимая задача']);
        $task->comments()->create(['user_id' => $alice->id, 'body' => 'Комментарий сотрудника']);
        $this->actingAs($m);

        $this->get('/admin')->assertOk();
        Livewire::test(TaskStatsOverview::class)
            ->assertSee('Открытые')
            ->assertSee('Просрочены')
            ->assertSee('На проверке')
            ->assertSee('Общие, не взяты')
            ->assertSee('Выполнено')
            ->assertSeeHtml('tab=open')
            ->assertSeeHtml('tab=overdue')
            ->assertSeeHtml('tab=review')
            ->assertSeeHtml('tab=shared')
            ->assertSeeHtml('tab=done');
        $this->get("/admin/tasks/{$task->id}")->assertOk()->assertSee('Видимая задача');
        $this->get("/admin/tasks/{$task->id}/edit")->assertOk();

        Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $task, 'pageClass' => ViewTask::class])
            ->assertOk()
            ->assertSee('Комментарий сотрудника')
            ->callAction(TestAction::make('create')->table(), ['body' => 'Ответ руководителя'])
            ->assertHasNoActionErrors();
        $this->assertSame(2, $task->comments()->count());
        Notification::assertSentTo($alice, TaskCommented::class);

        Livewire::test(AttachmentsRelationManager::class, ['ownerRecord' => $task, 'pageClass' => ViewTask::class])
            ->assertOk()
            ->callAction(TestAction::make('create')->table(), [
                'kind' => 'result',
                'path' => UploadedFile::fake()->create('итог.pdf', 10, 'application/pdf'),
            ])
            ->assertHasNoActionErrors();
        $file = $task->attachments()->firstOrFail();
        $this->assertSame(AttachmentKind::Result, $file->kind);
        $this->assertSame('итог.pdf', $file->original_name);
        Storage::disk('s3')->assertExists($file->path);
    }

    public function test_panel_rejects_tampered_upload_paths(): void
    {
        ['manager' => $m, 'alice' => $alice, 'bob' => $bob] = $this->org();
        $foreign = Task::factory()->create(['creator_id' => User::factory()->admin()->create()->id, 'assignee_id' => $bob->id]);
        Storage::disk('s3')->put("tasks/{$foreign->id}/result/secret.pdf", 'secret');
        $mine = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);
        $service = app(TaskAttachmentService::class);

        foreach (["tasks/{$foreign->id}/result/secret.pdf", 'tasks/uploads/../1/result/secret.pdf', 'tasks/uploads/missing.pdf'] as $path) {
            try {
                $service->register($mine, $path, 'x.pdf', $m, AttachmentKind::Attachment);
                $this->fail("Path accepted: {$path}");
            } catch (ValidationException) {
                // expected
            }
        }

        Storage::disk('s3')->assertExists("tasks/{$foreign->id}/result/secret.pdf");
        $this->assertSame(0, $mine->attachments()->count());
    }

    public function test_saving_edit_page_twice_does_not_duplicate_files(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);
        $this->actingAs($m);

        Livewire::test(EditTask::class, ['record' => $task->getRouteKey()])
            ->fillForm(['new_attachments' => [UploadedFile::fake()->image('a.png')]])
            ->call('save')
            ->assertHasNoFormErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1, $task->attachments()->count());
        $this->assertStringStartsWith("tasks/{$task->id}/attachment/", $task->attachments()->first()->path);
    }

    public function test_manager_cannot_manage_teams_or_force_delete(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);
        $this->actingAs($m);

        $this->get('/admin/teams')->assertForbidden();
        $this->assertFalse($m->can('forceDeleteAny', Task::class));
        $this->assertFalse($m->can('forceDelete', $task));
        $this->assertTrue($m->can('delete', $task));
    }

    public function test_task_form_requires_assignee_or_team(): void
    {
        ['manager' => $m] = $this->org();
        $this->actingAs($m);

        Livewire::test(CreateTask::class)
            ->fillForm(['title' => 'x', 'priority' => 'low', 'due_at' => now()->addDay()->format('Y-m-d H:i')])
            ->call('create')
            ->assertHasFormErrors(['assignee_id' => 'required_without']);
    }

    public function test_reassigning_in_panel_notifies_new_assignee(): void
    {
        ['manager' => $m, 'alice' => $alice, 'bob' => $bob] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);
        $this->actingAs($m);

        Livewire::test(EditTask::class, ['record' => $task->getRouteKey()])
            ->fillForm(['assignee_id' => $bob->id])
            ->call('save')
            ->assertHasNoFormErrors();

        Notification::assertSentTo($bob, TaskAssigned::class);
    }

    public function test_manager_list_is_scoped_and_users_page_is_admin_only(): void
    {
        ['manager' => $m, 'alice' => $alice, 'outsider' => $out] = $this->org();
        $mine = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);
        $foreign = Task::factory()->create(['assignee_id' => $out->id]);
        $this->actingAs($m);

        Livewire::test(ListTasks::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$foreign]);
        $this->get('/admin/users')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(ListUsers::class)->assertOk();
    }

    public function test_list_tabs_and_attention_widget_pick_the_right_tasks(): void
    {
        ['manager' => $m, 'alice' => $alice, 'outsider' => $out, 'team' => $team] = $this->org();
        $make = fn (array $attrs) => Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, ...$attrs]);
        $overdue = $make(['status' => TaskStatus::InProgress, 'due_at' => now()->subHour()]);
        $review = $make(['status' => TaskStatus::OnReview, 'due_at' => now()->addWeek()]);
        $later = $make(['status' => TaskStatus::New, 'due_at' => now()->addWeek()]);
        $done = $make(['status' => TaskStatus::Done, 'due_at' => now()->subDay()]);
        $shared = $make(['assignee_id' => null, 'team_id' => $team->id, 'status' => TaskStatus::New, 'due_at' => now()->addWeek()]);
        $trashed = $make(['status' => TaskStatus::OnReview, 'due_at' => now()->subHour()]);
        $trashed->delete();
        $foreign = Task::factory()->create(['assignee_id' => $out->id, 'status' => TaskStatus::OnReview, 'due_at' => now()->subHour()]);
        $this->actingAs($m);

        $tab = fn (string $key) => Livewire::withQueryParams(['tab' => $key])->test(ListTasks::class);
        $tab('overdue')->assertCanSeeTableRecords([$overdue])->assertCanNotSeeTableRecords([$review, $later, $done, $shared, $foreign, $trashed]);
        $tab('review')->assertCanSeeTableRecords([$review])->assertCanNotSeeTableRecords([$overdue, $later, $foreign, $trashed]);
        $tab('shared')->assertCanSeeTableRecords([$shared])->assertCanNotSeeTableRecords([$overdue, $review, $later, $trashed]);
        $tab('open')->assertCanSeeTableRecords([$overdue, $review, $later, $shared])->assertCanNotSeeTableRecords([$done, $foreign, $trashed]);
        $tab('done')->assertCanSeeTableRecords([$done])->assertCanNotSeeTableRecords([$overdue, $review, $later, $shared, $foreign, $trashed]);

        $tabs = $tab('all')->instance()->getTabs();
        $this->assertSame('1', $tabs['overdue']->getBadge());
        $this->assertSame('1', $tabs['review']->getBadge());
        $this->assertSame('1', $tabs['shared']->getBadge());

        Livewire::test(TasksNeedingAttention::class)
            ->assertCanSeeTableRecords([$overdue, $review])
            ->assertCanNotSeeTableRecords([$later, $done, $shared, $foreign, $trashed]);
    }

    public function test_attention_widget_limits_to_ten_tasks_ordered_by_due_date(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $tasks = collect(range(1, 12))->map(fn (int $i) => Task::factory()->create([
            'creator_id' => $m->id,
            'assignee_id' => $alice->id,
            'status' => TaskStatus::InProgress,
            'due_at' => now()->subHours(20 - $i),
        ]));
        $this->actingAs($m);

        $widget = Livewire::test(TasksNeedingAttention::class)
            ->assertCanSeeTableRecords($tasks->take(10))
            ->assertCanNotSeeTableRecords($tasks->skip(10));

        $this->assertSame(
            $tasks->take(10)->pluck('id')->all(),
            $widget->instance()->getTableRecords()->pluck('id')->all(),
        );
    }

    public function test_task_notifications_show_in_panel_bell_and_keep_api_shape(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'title' => 'Сверить счета']);

        $inactive = User::factory()->inactive()->create();
        $forManager = (new TaskOverdueForManager($task))->toArray($m);
        $forEmployee = (new TaskAssigned($task))->toArray($alice);
        $forInactive = (new TaskAssigned($task))->toArray($inactive);

        // API feed keys the Flutter app reads.
        $this->assertSame('task_overdue_manager', $forManager['type']);
        $this->assertSame($task->id, $forManager['task_id']);
        $this->assertNotEmpty($forManager['message']);
        // Filament keys: active users (staff and employees) get a link into the panel, inactive users do not.
        $this->assertSame('filament', $forManager['format']);
        $this->assertSame(e($forManager['message']), $forManager['body']);
        $this->assertStringEndsWith("/admin/tasks/{$task->id}", $forManager['actions'][0]['url']);
        $this->assertStringEndsWith("/admin/tasks/{$task->id}", $forEmployee['actions'][0]['url']);
        $this->assertSame([], $forInactive['actions']);

        $m->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'task_overdue_manager',
            'data' => $forManager,
        ]);
        $this->actingAs($m);

        $bell = Livewire::test(DatabaseNotifications::class);
        $this->assertSame(1, $bell->instance()->getUnreadNotificationsCount());
        $bell->set('isOpen', true)
            ->assertSee($forManager['title'])
            ->assertSee('Сверить счета');
    }

    public function test_panel_bell_escapes_user_text(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'title' => '<b>Отчёт</b>']);
        $comment = $task->comments()->create([
            'user_id' => $alice->id,
            'body' => '<a href="https://evil.example" style="position:fixed;inset:0">x</a>',
        ]);

        $data = (new TaskCommented($task, $comment))->toArray($m);
        $m->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'task_commented', 'data' => $data]);
        $this->actingAs($m);

        Livewire::test(DatabaseNotifications::class)
            ->set('isOpen', true)
            ->assertDontSeeHtml('<a href="https://evil.example"')
            ->assertDontSeeHtml('<b>Отчёт</b>')
            ->assertSee('Отчёт');
        // The API feed keeps the raw text; Flutter renders it as plain text.
        $this->assertStringContainsString('<a href=', $data['message']);
    }

    public function test_panel_register_reverts_moved_s3_files_when_transaction_rolls_back(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        Storage::disk('s3')->put('tasks/uploads/valid.png', 'png-bytes');
        $service = app(TaskAttachmentService::class);

        try {
            DB::transaction(function () use ($m, $alice, $service): void {
                $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);
                $service->register($task, 'tasks/uploads/valid.png', 'valid.png', $m, AttachmentKind::Attachment);
                // Second file missing causes transaction rollback.
                $service->register($task, 'tasks/uploads/missing.png', 'missing.png', $m, AttachmentKind::Attachment);
            });
            $this->fail('Expected ValidationException');
        } catch (ValidationException) {
            // expected
        }

        $this->assertSame(0, Task::count());
        $this->assertSame(['tasks/uploads/valid.png'], Storage::disk('s3')->allFiles());
    }

    public function test_employee_end_to_end_panel_workflow_and_comment_delete_authorization(): void
    {
        ['manager' => $m, 'alice' => $alice, 'team' => $team] = $this->org();
        $task = Task::factory()->create([
            'creator_id' => $m->id,
            'assignee_id' => null,
            'team_id' => $team->id,
            'status' => TaskStatus::New,
            'title' => 'Общая задача для сотрудника',
        ]);
        $managerComment = $task->comments()->create([
            'user_id' => $m->id,
            'body' => 'Комментарий руководителя',
        ]);

        $this->actingAs($alice);

        // Task list hides manager-only filters and shows the shared team task.
        Livewire::test(ListTasks::class)
            ->assertCanSeeTableRecords([$task])
            ->assertTableFilterHidden('assignee')
            ->assertTableFilterHidden('team')
            ->assertTableFilterHidden('trashed');

        // Employee accepts the shared task and moves it to OnReview from ViewTask.
        Livewire::test(ViewTask::class, ['record' => $task->getRouteKey()])
            ->assertActionVisible('accept')
            ->assertActionHidden('edit')
            ->callAction('accept')
            ->assertActionVisible('changeStatus')
            ->callAction('changeStatus', data: ['status' => TaskStatus::OnReview->value]);

        $task->refresh();
        $this->assertSame($alice->id, $task->assignee_id);
        $this->assertSame(TaskStatus::OnReview, $task->status);

        // Employee can comment and delete own comment, but cannot delete manager's comment.
        $comments = Livewire::test(CommentsRelationManager::class, [
            'ownerRecord' => $task,
            'pageClass' => ViewTask::class,
        ]);

        $comments->callAction(TestAction::make('create')->table(), ['body' => 'Готово, проверьте']);
        $aliceComment = $task->comments()->where('user_id', $alice->id)->first();
        $this->assertNotNull($aliceComment);

        $comments->assertActionHidden(TestAction::make('delete')->table($managerComment))
            ->assertActionVisible(TestAction::make('delete')->table($aliceComment));

        // Server-side authorization prevents deleting another user's comment even on direct Livewire call.
        $comments->call('mountAction', 'delete', [], ['table' => true, 'recordKey' => (string) $managerComment->getKey()]);
        $this->assertDatabaseHas('task_comments', ['id' => $managerComment->id]);

        // Deleting own comment succeeds.
        $comments->callAction(TestAction::make('delete')->table($aliceComment));
        $this->assertDatabaseMissing('task_comments', ['id' => $aliceComment->id]);
    }
}
