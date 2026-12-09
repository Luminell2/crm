<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_logs_in_and_gets_token(): void
    {
        $user = User::factory()->create(['email' => 'emp@example.com']);

        $token = $this->postJson('/api/auth/login', ['email' => 'emp@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.role', 'employee')
            ->json('token');

        $this->withToken($token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.email', 'emp@example.com');
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create(['email' => 'emp@example.com']);

        $this->postJson('/api/auth/login', ['email' => 'emp@example.com', 'password' => 'nope'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        User::factory()->inactive()->create(['email' => 'gone@example.com']);

        $this->postJson('/api/auth/login', ['email' => 'gone@example.com', 'password' => 'password'])
            ->assertUnprocessable();
    }

    public function test_login_is_throttled_per_account(): void
    {
        User::factory()->create(['email' => 'emp@example.com']);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'emp@example.com', 'password' => 'nope'])->assertUnprocessable();
        }
        $this->postJson('/api/auth/login', ['email' => 'emp@example.com', 'password' => 'nope'])->assertTooManyRequests();

        // a colleague from the same IP is not locked out
        User::factory()->create(['email' => 'other@example.com']);
        $this->postJson('/api/auth/login', ['email' => 'other@example.com', 'password' => 'password'])->assertOk();
    }

    public function test_logout_revokes_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('t')->plainTextToken;

        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_api_requires_authentication(): void
    {
        $this->getJson('/api/tasks')->assertUnauthorized();
    }

    public function test_active_users_can_access_panel_and_inactive_users_cannot(): void
    {
        $employee = User::factory()->create();
        $inactive = User::factory()->create(['is_active' => false]);
        $manager = User::factory()->manager()->create();

        $this->actingAs($employee)->get('/admin')->assertOk();
        $this->actingAs($employee)->get('/admin/tasks')->assertOk();
        $this->actingAs($employee)->get('/admin/tasks-kanban')->assertOk();
        $this->actingAs($employee)->get('/admin/teams')->assertForbidden();
        $this->actingAs($employee)->get('/admin/users')->assertForbidden();
        $this->actingAs($employee)->get('/admin/tasks/create')->assertForbidden();

        $this->actingAs($inactive)->get('/admin')->assertForbidden();
        $this->actingAs($manager)->get('/admin')->assertOk();
    }
}
