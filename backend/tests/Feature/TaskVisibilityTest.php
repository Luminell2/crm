<?php

namespace Tests\Feature;

use App\Enums\AttachmentKind;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TaskVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('s3');
    }

    public function test_active_users_see_all_tasks_and_scope_filters_work(): void
    {
        ['manager' => $m, 'alice' => $alice, 'bob' => $bob, 'outsider' => $out, 'team' => $team] = $this->org();

        $own = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);
        $shared = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => null, 'team_id' => $team->id]);
        $bobs = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $bob->id, 'team_id' => $team->id]);
        $foreign = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $out->id]);

        $ids = $this->actingAs($alice)->getJson('/api/tasks')->assertOk()->json('data.*.id');
        $this->assertEqualsCanonicalizing([$own->id, $shared->id, $bobs->id, $foreign->id], $ids);

        $this->getJson('/api/tasks?scope=mine')->assertJsonPath('data.0.id', $own->id)->assertJsonCount(1, 'data');
        $this->getJson('/api/tasks?scope=shared')->assertJsonPath('data.0.id', $shared->id)->assertJsonCount(1, 'data');

        $this->getJson("/api/tasks/{$bobs->id}")->assertOk();
        $this->getJson('/api/tasks/999999')->assertNotFound()->assertExactJson(['message' => 'Не найдено.']);
        $this->getJson("/api/tasks/{$foreign->id}")->assertOk();
        $this->getJson("/api/tasks/{$shared->id}")->assertOk()->assertJsonPath('data.permissions.accept', true);

        $inactive = User::factory()->inactive()->create();
        $this->actingAs($inactive)->getJson("/api/tasks/{$shared->id}")->assertUnauthorized();
    }

    public function test_search_matches_title_regardless_of_case_and_escapes_wildcards(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $report = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'title' => 'Quarterly Report']);
        $pct = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'title' => 'Discount 50%']);
        Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'title' => 'Discount 500']);
        $under = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'title' => 'sprint_1']);
        Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'title' => 'sprintX1']);
        Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'title' => 'Fix login']);

        $this->actingAs($alice)->getJson('/api/tasks?search=quarterly')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $report->id);
        $this->getJson('/api/tasks?search=%25')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $pct->id);
        $this->getJson('/api/tasks?search=50%25')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $pct->id);
        $this->getJson('/api/tasks?search=sprint_1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $under->id);
    }

    public function test_active_users_can_download_task_files_and_signed_urls_work(): void
    {
        ['manager' => $m, 'alice' => $alice, 'bob' => $bob] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $bob->id]);
        Storage::disk('s3')->put('tasks/x/spec.pdf', 'secret');
        $file = TaskAttachment::create([
            'task_id' => $task->id, 'user_id' => $m->id, 'kind' => AttachmentKind::Attachment,
            'disk' => 's3', 'path' => 'tasks/x/spec.pdf', 'original_name' => 'spec.pdf', 'mime_type' => 'application/pdf', 'size' => 6,
        ]);

        $this->actingAs($alice)->get("/api/attachments/{$file->id}/download")->assertOk();
        $this->actingAs($alice)->postJson("/api/tasks/{$task->id}/comments", ['body' => 'hi'])->assertCreated();
        $this->actingAs($alice)->deleteJson("/api/attachments/{$file->id}")->assertForbidden();

        $response = $this->actingAs($bob)->get("/api/attachments/{$file->id}/download")->assertOk();
        $this->assertSame('secret', $response->streamedContent());

        // Signed link from the task payload works without a token; a tampered one does not.
        $signed = $this->actingAs($bob)->getJson("/api/tasks/{$task->id}")->json('data.attachments.0.signed_url');
        $this->app['auth']->forgetGuards();
        $this->assertSame('secret', $this->get($signed)->assertOk()->streamedContent());
        $this->get(preg_replace('/signature=\w+/', 'signature=deadbeef', $signed))->assertForbidden();
    }

    public function test_all_active_roles_see_workspace_tasks_while_inactive_users_see_none(): void
    {
        ['manager' => $m, 'alice' => $alice, 'outsider' => $out] = $this->org();
        $otherManager = User::factory()->manager()->create();

        $subordinate = Task::factory()->create(['creator_id' => $otherManager->id, 'assignee_id' => $alice->id]);
        $created = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $out->id]);
        $unrelated = Task::factory()->create(['creator_id' => $otherManager->id, 'assignee_id' => $out->id]);

        $ids = $this->actingAs($m)->getJson('/api/tasks')->json('data.*.id');
        $this->assertEqualsCanonicalizing([$subordinate->id, $created->id, $unrelated->id], $ids);

        $admin = User::factory()->admin()->create();
        $this->assertCount(3, $this->actingAs($admin)->getJson('/api/tasks')->json('data'));

        $inactive = User::factory()->inactive()->create();
        $this->assertSame(0, Task::query()->visibleTo($inactive)->count());
    }

    public function test_filters_by_status_priority_and_overdue(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'priority' => 'urgent']);
        $late = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'priority' => 'low']);
        $late->forceFill(['due_at' => now()->subHour()])->saveQuietly();
        $lateReview = Task::factory()->create([
            'creator_id' => $m->id,
            'assignee_id' => $alice->id,
            'priority' => 'high',
            'status' => TaskStatus::OnReview,
        ]);
        $lateReview->forceFill(['due_at' => now()->subHour()])->saveQuietly();

        $this->actingAs($alice)->getJson('/api/tasks?priority=urgent')->assertJsonCount(1, 'data');
        $this->getJson('/api/tasks?overdue=1')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $late->id)
            ->assertJsonPath('data.0.is_overdue', true);
        $this->getJson("/api/tasks/{$lateReview->id}")
            ->assertOk()
            ->assertJsonPath('data.is_overdue', false);
    }
}
