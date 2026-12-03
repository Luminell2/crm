<?php

namespace Database\Seeders;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Notification;

/**
 * Demo organisation for local development. All passwords are "password".
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(['email' => 'admin@crm.local'], [
            'name' => 'Администратор', 'password' => 'password', 'role' => UserRole::Admin,
        ]);
        $manager = User::updateOrCreate(['email' => 'manager@crm.local'], [
            'name' => 'Айгерим Руководитель', 'password' => 'password', 'role' => UserRole::Manager, 'position' => 'Руководитель отдела',
        ]);
        $ivan = User::updateOrCreate(['email' => 'ivan@crm.local'], [
            'name' => 'Иван Петров', 'password' => 'password', 'role' => UserRole::Employee, 'position' => 'Разработчик', 'manager_id' => $manager->id,
        ]);
        $maria = User::updateOrCreate(['email' => 'maria@crm.local'], [
            'name' => 'Мария Ким', 'password' => 'password', 'role' => UserRole::Employee, 'position' => 'Дизайнер', 'manager_id' => $manager->id,
        ]);

        $team = Team::updateOrCreate(['name' => 'Отдел разработки'], ['lead_id' => $manager->id]);
        $team->members()->syncWithoutDetaching([$ivan->id, $maria->id]);

        if (Task::query()->exists()) {
            return;
        }

        // Demo data should not flood the mail catcher.
        Notification::fake();

        $tasks = [
            ['Подготовить отчёт по продажам', $ivan, TaskPriority::High, TaskStatus::InProgress, now()->addDay()->setTime(18, 0)],
            ['Обновить макет главной страницы', $maria, TaskPriority::Medium, TaskStatus::New, now()->addDays(3)->setTime(12, 0)],
            ['Исправить ошибку оплаты', $ivan, TaskPriority::Urgent, TaskStatus::New, now()->addHours(5)],
            ['Проверить договоры поставщиков', null, TaskPriority::Low, TaskStatus::New, now()->addDays(5)->setTime(17, 0)],
            ['Собрать обратную связь клиентов', $maria, TaskPriority::Medium, TaskStatus::OnReview, now()->subDay()],
        ];

        foreach ($tasks as [$title, $assignee, $priority, $status, $due]) {
            Task::create([
                'title' => $title,
                'description' => 'Демо-задача. '.$title.'.',
                'creator_id' => $manager->id,
                'assignee_id' => $assignee?->id,
                'team_id' => $team->id,
                'priority' => $priority,
                'status' => $status,
                'due_at' => $due,
            ]);
        }

        Task::where('title', 'Подготовить отчёт по продажам')->first()
            ?->comments()->create(['user_id' => $ivan->id, 'body' => 'Взял в работу, к вечеру пришлю черновик.']);

    }
}
