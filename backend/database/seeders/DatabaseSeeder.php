<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Base accounts and initial team for local development. All passwords are "password".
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
    }
}
