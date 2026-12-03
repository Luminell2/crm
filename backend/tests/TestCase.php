<?php

namespace Tests;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** @return array{manager: User, alice: User, bob: User, outsider: User, team: Team} */
    protected function org(): array
    {
        $manager = User::factory()->manager()->create(['name' => 'Manager']);
        $alice = User::factory()->create(['name' => 'Alice', 'manager_id' => $manager->id]);
        $bob = User::factory()->create(['name' => 'Bob', 'manager_id' => $manager->id]);
        $outsider = User::factory()->create(['name' => 'Outsider']);
        $team = Team::factory()->create(['name' => 'Dev', 'lead_id' => $manager->id]);
        $team->members()->attach([$alice->id, $bob->id]);

        return compact('manager', 'alice', 'bob', 'outsider', 'team');
    }
}
