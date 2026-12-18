<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskDueToday;
use App\Notifications\TaskDueTomorrow;
use App\Notifications\TaskOverdue;
use App\Notifications\TaskOverdueForManager;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TaskRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function at(string $localTime): void
    {
        $this->travelTo(CarbonImmutable::parse($localTime, 'Asia/Almaty'));
    }

    private function remind(): void
    {
        $this->artisan('tasks:send-reminders')->assertSuccessful();
    }

    public function test_day_before_reminder_is_sent_once_after_reminder_hour(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $this->at('2026-12-10 08:00');
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'due_at' => '2026-12-11 18:00']);

        $this->remind();
        Notification::assertNotSentTo($alice, TaskDueTomorrow::class);

        $this->at('2026-12-10 09:05');
        $this->remind();
        $this->remind();
        Notification::assertSentToTimes($alice, TaskDueTomorrow::class, 1);
        Notification::assertNotSentTo($alice, TaskDueToday::class);
        $this->assertNotNull($task->fresh()->reminded_day_before_at);
    }

    public function test_due_today_reminder(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $this->at('2026-12-11 07:00');
        Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'due_at' => '2026-12-11 18:00']);

        $this->at('2026-12-11 09:00');
        $this->remind();
        $this->remind();

        Notification::assertSentToTimes($alice, TaskDueToday::class, 1);
        Notification::assertNotSentTo($alice, TaskOverdue::class);
    }

    public function test_early_morning_deadline_gets_due_today_two_hours_before(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $this->at('2026-12-10 20:00');
        Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'due_at' => '2026-12-11 07:30']);

        $this->at('2026-12-11 05:00');
        $this->remind();
        Notification::assertNotSentTo($alice, TaskDueToday::class);

        $this->at('2026-12-11 05:35');
        $this->remind();
        $this->remind();
        Notification::assertSentToTimes($alice, TaskDueToday::class, 1);
    }

    public function test_overdue_notifies_assignee_and_supervisors_once(): void
    {
        ['manager' => $m, 'alice' => $alice, 'team' => $team] = $this->org();
        $lead = User::factory()->manager()->create();
        $team->update(['lead_id' => $lead->id]);
        $this->at('2026-12-11 10:00');
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'team_id' => $team->id, 'due_at' => '2026-12-11 12:00']);

        $this->at('2026-12-11 12:01');
        $this->remind();
        $this->remind();

        Notification::assertSentToTimes($alice, TaskOverdue::class, 1);
        // assignee's manager (also creator) and the team lead
        Notification::assertSentToTimes($m, TaskOverdueForManager::class, 1);
        Notification::assertSentToTimes($lead, TaskOverdueForManager::class, 1);
        Notification::assertNotSentTo($alice, TaskOverdueForManager::class);
        $this->assertNotNull($task->fresh()->overdue_notified_at);
    }

    public function test_unaccepted_shared_task_overdue_goes_to_manager(): void
    {
        ['manager' => $m, 'team' => $team] = $this->org();
        $this->at('2026-12-11 10:00');
        Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => null, 'team_id' => $team->id, 'due_at' => '2026-12-11 11:00']);

        $this->at('2026-12-11 11:30');
        $this->remind();

        Notification::assertSentToTimes($m, TaskOverdueForManager::class, 1);
        Notification::assertNotSentTo($team->members()->first(), TaskOverdue::class);
    }

    public function test_closed_tasks_get_no_reminders(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $this->at('2026-12-10 10:00');
        Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'due_at' => '2026-12-11 10:00', 'status' => TaskStatus::Done]);
        Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'due_at' => '2026-12-10 10:30', 'status' => TaskStatus::Cancelled]);

        $this->remind();
        $this->at('2026-12-12 10:00');
        $this->remind();

        foreach ([TaskDueTomorrow::class, TaskDueToday::class, TaskOverdue::class, TaskOverdueForManager::class] as $type) {
            Notification::assertNotSentTo([$alice, $m], $type);
        }
    }

    public function test_on_review_tasks_are_not_overdue_and_get_no_reminders(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $this->at('2026-12-10 10:00');
        $task = Task::factory()->create([
            'creator_id' => $m->id,
            'assignee_id' => $alice->id,
            'due_at' => '2026-12-11 10:00',
            'status' => TaskStatus::OnReview,
        ]);

        $this->remind();
        $this->at('2026-12-12 10:00');
        $this->remind();

        $this->assertFalse($task->fresh()->isOverdue());
        foreach ([TaskDueTomorrow::class, TaskDueToday::class, TaskOverdue::class, TaskOverdueForManager::class] as $type) {
            Notification::assertNotSentTo([$alice, $m], $type);
        }
    }

    public function test_moving_the_deadline_rearms_reminders(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $this->at('2026-12-11 10:00');
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'due_at' => '2026-12-11 11:00']);

        $this->at('2026-12-11 11:30');
        $this->remind();
        Notification::assertSentToTimes($alice, TaskOverdue::class, 1);

        $task->update(['due_at' => '2026-12-12 15:00']);
        $this->remind();
        Notification::assertSentToTimes($alice, TaskDueTomorrow::class, 1);

        $this->at('2026-12-12 15:01');
        $this->remind();
        Notification::assertSentToTimes($alice, TaskOverdue::class, 2);
    }

    public function test_failed_dispatch_is_retried_on_next_run(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $this->at('2026-12-11 10:00');
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'due_at' => '2026-12-11 11:00']);
        $this->at('2026-12-11 11:30');

        // Queue/mail outage: every notify() call throws.
        $this->app->instance(ChannelManager::class, new class($this->app) extends ChannelManager
        {
            public function send($notifiables, $notification)
            {
                throw new \RuntimeException('queue down');
            }
        });
        $this->remind();
        $this->assertNull($task->fresh()->overdue_notified_at);

        Notification::fake();
        $this->remind();
        Notification::assertSentToTimes($alice, TaskOverdue::class, 1);
        $this->assertNotNull($task->fresh()->overdue_notified_at);
    }

    public function test_notifications_are_stored_for_the_in_app_feed_and_mailed(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $this->at('2026-12-11 10:00');
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id, 'due_at' => '2026-12-11 11:00']);
        $notification = new TaskOverdue($task);

        $this->assertSame(['database', 'mail'], $notification->via($alice));
        $payload = $notification->toArray($alice);
        $this->assertSame('task_overdue', $payload['type']);
        $this->assertSame($task->id, $payload['task_id']);
        $this->assertStringContainsString($task->title, $notification->toMail($alice)->subject);
    }
}
