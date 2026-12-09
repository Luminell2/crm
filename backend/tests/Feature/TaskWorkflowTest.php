<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use App\Notifications\SharedTaskAvailable;
use App\Notifications\TaskAssigned;
use App\Notifications\TaskCommented;
use App\Notifications\TaskStatusChanged;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TaskWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('s3');
    }

    public function test_manager_creates_task_with_files_and_assignee_is_notified(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();

        $response = $this->actingAs($m)->post('/api/tasks', [
            'title' => 'Подготовить отчёт',
            'description' => 'Квартальный отчёт по продажам',
            'assignee_id' => $alice->id,
            'priority' => 'urgent',
            'due_at' => now()->addDays(2)->format('Y-m-d H:i'),
            'attachments' => [
                UploadedFile::fake()->image('screen.png'),
                UploadedFile::fake()->create('brief.pdf', 100, 'application/pdf'),
            ],
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.priority', 'urgent')
            ->assertJsonPath('data.assignee.id', $alice->id)
            ->assertJsonPath('data.creator.id', $m->id)
            ->assertJsonCount(2, 'data.attachments');

        $task = Task::firstOrFail();
        $this->assertCount(2, $task->attachments);
        foreach ($task->attachments as $file) {
            Storage::disk('s3')->assertExists($file->path);
        }
        $this->assertSame('screen.png', $task->attachments->firstWhere('mime_type', 'image/png')->original_name);

        Notification::assertSentTo($alice, TaskAssigned::class, fn ($n) => $n->task->is($task));
        Notification::assertNotSentTo($m, TaskAssigned::class);
    }

    public function test_utc_deadline_is_stored_in_app_timezone(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00', 'Asia/Almaty'));

        $this->actingAs($m)->postJson('/api/tasks', [
            'title' => 'UTC', 'priority' => 'low', 'assignee_id' => $alice->id,
            'due_at' => '2026-12-11T13:00:00.000Z',
        ])->assertCreated()->assertJsonPath('data.due_at', '2026-12-11T18:00:00+05:00');

        $this->assertSame('2026-12-11 18:00:00', Task::firstOrFail()->getRawOriginal('due_at'));
    }

    public function test_task_needs_assignee_or_team_and_future_deadline(): void
    {
        ['manager' => $m] = $this->org();

        $this->actingAs($m)->postJson('/api/tasks', [
            'title' => 'x', 'priority' => 'low', 'due_at' => now()->subDay()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['team_id', 'due_at']);

        $this->postJson('/api/tasks', [
            'title' => 'x', 'priority' => 'bogus', 'due_at' => now()->addDay()->toIso8601String(), 'assignee_id' => $m->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['priority']);
    }

    public function test_employee_can_create_and_edit_tasks_but_only_creator_or_admin_can_delete(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);

        $createdId = $this->actingAs($alice)->postJson('/api/tasks', [
            'title' => 'Задача от сотрудника', 'priority' => 'low', 'due_at' => now()->addDay()->toIso8601String(), 'assignee_id' => $alice->id,
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/tasks/{$task->id}", ['title' => 'Обновлено сотрудником'])->assertOk();
        $this->deleteJson("/api/tasks/{$task->id}")->assertForbidden();
        $this->deleteJson("/api/tasks/{$createdId}")->assertOk();
    }

    public function test_shared_task_notifies_team_and_first_member_accepts_it(): void
    {
        ['manager' => $m, 'alice' => $alice, 'bob' => $bob, 'outsider' => $out, 'team' => $team] = $this->org();

        $this->actingAs($m)->postJson('/api/tasks', [
            'title' => 'Общая', 'priority' => 'medium', 'team_id' => $team->id,
            'due_at' => now()->addDay()->toIso8601String(),
        ])->assertCreated()->assertJsonPath('data.is_shared', true);
        $task = Task::firstOrFail();

        Notification::assertSentTo([$alice, $bob], SharedTaskAvailable::class);
        Notification::assertNotSentTo($out, SharedTaskAvailable::class);

        $this->actingAs($alice)->postJson("/api/tasks/{$task->id}/accept")
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $alice->id)
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.is_shared', false);

        $this->assertNotNull($task->fresh()->accepted_at);
        Notification::assertNotSentTo($alice, TaskAssigned::class);
        Notification::assertSentTo($m, TaskStatusChanged::class);

        // Once taken it is no longer shared and Bob cannot grab it.
        $this->actingAs($bob)->getJson('/api/tasks?scope=shared')->assertJsonCount(0, 'data');
        $this->postJson("/api/tasks/{$task->id}/accept")->assertForbidden();
    }

    public function test_assignee_accepts_assigned_task(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);

        $this->actingAs($alice)->postJson("/api/tasks/{$task->id}/accept")
            ->assertOk()->assertJsonPath('data.status', 'in_progress');
    }

    public function test_assignee_changes_status_but_cannot_cancel(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);

        $this->actingAs($alice)->patchJson("/api/tasks/{$task->id}/status", ['status' => 'on_review'])
            ->assertOk()->assertJsonPath('data.status', 'on_review');

        $this->patchJson("/api/tasks/{$task->id}/status", ['status' => 'done'])
            ->assertOk()->assertJsonPath('data.status', 'done');
        $this->assertNotNull($task->fresh()->completed_at);

        $this->patchJson("/api/tasks/{$task->id}/status", ['status' => 'cancelled'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->patchJson("/api/tasks/{$task->id}/status", ['status' => 'in_progress'])->assertOk();
        $this->assertNull($task->fresh()->completed_at);

        $this->actingAs($m)->patchJson("/api/tasks/{$task->id}/status", ['status' => 'cancelled'])->assertOk();
        $this->assertSame(TaskStatus::Cancelled, $task->fresh()->status);
    }

    public function test_comments_are_listed_and_notify_the_other_side(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);

        $this->actingAs($alice)->postJson("/api/tasks/{$task->id}/comments", ['body' => 'Нужны доступы'])
            ->assertCreated()->assertJsonPath('data.author.id', $alice->id);
        $this->postJson("/api/tasks/{$task->id}/comments", ['body' => ''])->assertUnprocessable();

        Notification::assertSentTo($m, TaskCommented::class);
        Notification::assertNotSentTo($alice, TaskCommented::class);

        $this->getJson("/api/tasks/{$task->id}/comments")->assertOk()->assertJsonPath('data.0.body', 'Нужны доступы');
        $this->getJson("/api/tasks/{$task->id}")->assertJsonCount(1, 'data.comments');
    }

    public function test_assignee_uploads_result_files(): void
    {
        ['manager' => $m, 'alice' => $alice, 'bob' => $bob] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);

        $this->actingAs($alice)->post("/api/tasks/{$task->id}/attachments", [
            'kind' => 'result',
            'files' => [UploadedFile::fake()->create('report.xlsx', 20)],
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.0.kind', 'result')
            ->assertJsonPath('data.0.name', 'report.xlsx');

        $file = $task->results()->firstOrFail();
        Storage::disk('s3')->assertExists($file->path);
        $this->assertStringStartsWith("tasks/{$task->id}/result/", $file->path);

        // Manager (creator) and teammates can download/upload, only author/creator/admin can delete attachments.
        $this->actingAs($m)->get("/api/attachments/{$file->id}/download")->assertOk();
        $this->actingAs($bob)->deleteJson("/api/attachments/{$file->id}")->assertForbidden();
        $this->actingAs($bob)->post("/api/tasks/{$task->id}/attachments", [
            'files' => [UploadedFile::fake()->create('x.txt', 1)],
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->actingAs($alice)->deleteJson("/api/attachments/{$file->id}")->assertOk();
        Storage::disk('s3')->assertMissing($file->path);
    }

    public function test_reassignment_notifies_new_assignee_and_resets_reminders(): void
    {
        ['manager' => $m, 'alice' => $alice, 'bob' => $bob] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);
        $task->forceFill(['reminded_day_before_at' => now(), 'overdue_notified_at' => now()])->saveQuietly();

        $this->actingAs($m)->patchJson("/api/tasks/{$task->id}", ['assignee_id' => $bob->id])->assertOk();

        Notification::assertSentTo($bob, TaskAssigned::class);
        $fresh = $task->fresh();
        $this->assertNull($fresh->reminded_day_before_at);
        // lateness belongs to the deadline: managers are not alerted again
        $this->assertNotNull($fresh->overdue_notified_at);

        $this->patchJson("/api/tasks/{$task->id}", ['due_at' => now()->addDays(5)->toIso8601String()])->assertOk();
        $this->assertNull($task->fresh()->overdue_notified_at);
    }

    public function test_non_creator_can_edit_task_but_cannot_delete_it(): void
    {
        ['manager' => $m] = $this->org();
        $admin = User::factory()->admin()->create();
        $task = Task::factory()->create(['creator_id' => $admin->id, 'assignee_id' => $m->id]);

        $this->actingAs($m)->getJson("/api/tasks/{$task->id}")->assertOk()
            ->assertJsonPath('data.permissions.update', true);
        $this->patchJson("/api/tasks/{$task->id}", ['due_at' => now()->addMonth()->toIso8601String()])->assertOk();
        $this->deleteJson("/api/tasks/{$task->id}")->assertForbidden();
        $this->patchJson("/api/tasks/{$task->id}/status", ['status' => 'done'])->assertOk();
    }

    public function test_edit_cannot_leave_task_without_assignee_and_team(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);

        $this->actingAs($m)->patchJson("/api/tasks/{$task->id}", ['assignee_id' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('team_id');
    }

    public function test_active_employee_can_reopen_cancelled_task_and_attach_files(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'status' => TaskStatus::Cancelled]);

        $this->actingAs($alice)->patchJson("/api/tasks/{$task->id}/status", ['status' => 'done'])
            ->assertOk()->assertJsonPath('data.status', 'done');

        $this->post("/api/tasks/{$task->id}/attachments", [
            'kind' => 'attachment',
            'files' => [UploadedFile::fake()->create('a.txt', 1)],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.0.kind', 'attachment');
    }

    public function test_accepting_own_task_keeps_review_status(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'status' => TaskStatus::OnReview]);

        $this->actingAs($alice)->postJson("/api/tasks/{$task->id}/accept")->assertOk()->assertJsonPath('data.status', 'on_review');
    }

    public function test_deactivated_employee_loses_api_access(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('t')->plainTextToken;
        $this->withToken($token)->getJson('/api/tasks')->assertOk();

        $user->update(['is_active' => false]);

        $this->assertSame(0, $user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/tasks')->assertUnauthorized();
    }

    public function test_inactive_user_with_surviving_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('t')->plainTextToken;
        User::query()->whereKey($user->id)->update(['is_active' => false]); // bypasses the model hook

        $this->withToken($token)->getJson('/api/tasks')->assertUnauthorized();
    }

    public function test_uploaded_svg_is_downloaded_not_rendered(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);

        $this->actingAs($alice)->post("/api/tasks/{$task->id}/attachments", [
            'files' => [UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.0.is_image', false);

        $file = $task->attachments()->firstOrFail();
        $response = $this->get("/api/attachments/{$file->id}/download")->assertOk();
        $this->assertStringStartsWith('attachment', $response->headers->get('Content-Disposition'));
        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('sandbox', $response->headers->get('Content-Security-Policy'));
    }

    public function test_notifications_feed_and_mark_read(): void
    {
        $user = User::factory()->create();
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'task_assigned',
            'data' => ['type' => 'task_assigned', 'title' => 'Новая задача', 'message' => 'm', 'task_id' => 1],
        ]);

        $id = $this->actingAs($user)->getJson('/api/notifications')
            ->assertOk()->assertJsonPath('meta.unread_count', 1)->assertJsonPath('data.0.type', 'task_assigned')
            ->json('data.0.id');

        $this->postJson("/api/notifications/{$id}/read")->assertOk();
        $this->getJson('/api/notifications')->assertJsonPath('meta.unread_count', 0);
    }

    public function test_api_task_creation_and_multi_upload_delete_s3_files_on_rollback(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();

        $seen = 0;
        TaskAttachment::creating(function () use (&$seen): void {
            if (++$seen === 2) {
                throw new \RuntimeException('Simulated failure on second attachment');
            }
        });

        try {
            $this->actingAs($m)->post('/api/tasks', [
                'title' => 'Откат задачи',
                'assignee_id' => $alice->id,
                'priority' => 'medium',
                'due_at' => now()->addDay()->toIso8601String(),
                'attachments' => [
                    UploadedFile::fake()->image('one.png'),
                    UploadedFile::fake()->image('two.png'),
                ],
            ], ['Accept' => 'application/json'])->assertStatus(500);
        } finally {
            TaskAttachment::flushEventListeners();
        }

        $this->assertSame(0, Task::count());
        $this->assertSame(0, TaskAttachment::count());
        $this->assertSame([], Storage::disk('s3')->allFiles());

        // Multi-file upload on existing task is also transactional across DB and S3.
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);
        $seen = 0;
        TaskAttachment::creating(function () use (&$seen): void {
            if (++$seen === 2) {
                throw new \RuntimeException('Simulated failure on second upload');
            }
        });

        try {
            $this->actingAs($alice)->post("/api/tasks/{$task->id}/attachments", [
                'files' => [
                    UploadedFile::fake()->create('first.pdf', 10),
                    UploadedFile::fake()->create('second.pdf', 10),
                ],
            ], ['Accept' => 'application/json'])->assertStatus(500);
        } finally {
            TaskAttachment::flushEventListeners();
        }

        $this->assertSame(0, TaskAttachment::count());
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }
}
