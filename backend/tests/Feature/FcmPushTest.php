<?php

namespace Tests\Feature;

use App\Models\DeviceToken;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\TaskAssigned;
use App\Notifications\TaskCommented;
use App\Notifications\TaskStatusChanged;
use App\Services\FcmClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FcmPushTest extends TestCase
{
    use RefreshDatabase;

    private function generateCredentialsJson(string $projectId = 'crm-test-project'): string
    {
        $resource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($resource);

        $privateKey = '';
        openssl_pkey_export($resource, $privateKey);

        return json_encode([
            'type' => 'service_account',
            'project_id' => $projectId,
            'client_email' => 'firebase-adminsdk@'.$projectId.'.iam.gserviceaccount.com',
            'private_key' => $privateKey,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ], JSON_THROW_ON_ERROR);
    }

    private function enableFakeFirebase(bool $base64 = false, string $projectId = 'crm-test-project'): void
    {
        Cache::flush();
        $json = $this->generateCredentialsJson($projectId);

        config()->set('services.firebase', [
            'enabled' => true,
            'project_id' => $projectId,
            'credentials' => null,
            'credentials_json' => $base64 ? base64_encode($json) : $json,
        ]);
    }

    public function test_user_can_register_update_and_reassign_device_token(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $this->actingAs($alice)->postJson('/api/device-tokens', [
            'token' => 'fcm-token-123',
            'platform' => 'android',
            'device_name' => 'Pixel 8',
        ])->assertOk()
            ->assertJsonPath('data.platform', 'android')
            ->assertJsonPath('data.device_name', 'Pixel 8');

        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $alice->id,
            'token' => 'fcm-token-123',
            'platform' => 'android',
            'device_name' => 'Pixel 8',
        ]);

        // Same user updates device metadata without creating a duplicate row.
        $this->actingAs($alice)->postJson('/api/device-tokens', [
            'token' => 'fcm-token-123',
            'platform' => 'android',
            'device_name' => 'Pixel 8 Pro',
        ])->assertOk();
        $this->assertDatabaseCount('device_tokens', 1);

        // Logging in on the same physical device as another user reassigns the token.
        $this->actingAs($bob)->postJson('/api/device-tokens', [
            'token' => 'fcm-token-123',
            'platform' => 'android',
            'device_name' => 'Pixel 8 Pro',
        ])->assertOk();

        $this->assertDatabaseCount('device_tokens', 1);
        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $bob->id,
            'token' => 'fcm-token-123',
        ]);
    }

    public function test_device_token_validation_rejects_invalid_payloads(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/device-tokens', [
            'token' => '',
            'platform' => 'desktop',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['token', 'platform']);
    }

    public function test_user_can_delete_only_own_token_and_logout_unregisters_token(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        DeviceToken::query()->create(['user_id' => $alice->id, 'token' => 'alice-tok', 'platform' => 'web']);
        DeviceToken::query()->create(['user_id' => $bob->id, 'token' => 'bob-tok', 'platform' => 'ios']);

        // Alice cannot delete Bob's token.
        $this->actingAs($alice)->deleteJson('/api/device-tokens', ['token' => 'bob-tok'])->assertOk();
        $this->assertDatabaseHas('device_tokens', ['token' => 'bob-tok', 'user_id' => $bob->id]);

        // Alice can delete her own token.
        $this->actingAs($alice)->deleteJson('/api/device-tokens', ['token' => 'alice-tok'])->assertOk();
        $this->assertDatabaseMissing('device_tokens', ['token' => 'alice-tok']);

        // Logout with device_token removes that device token too.
        DeviceToken::query()->create(['user_id' => $bob->id, 'token' => 'bob-logout-tok', 'platform' => 'android']);
        $apiToken = $bob->createToken('flutter')->plainTextToken;

        $this->app['auth']->forgetGuards();
        $this->withToken($apiToken)->postJson('/api/auth/logout', ['device_token' => 'bob-logout-tok'])->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseMissing('device_tokens', ['token' => 'bob-logout-tok']);
        $this->assertDatabaseHas('device_tokens', ['token' => 'bob-tok']);
    }

    public function test_deactivating_user_removes_device_tokens_and_channel_skips_inactive_users(): void
    {
        $this->enableFakeFirebase();
        Http::fake();

        $user = User::factory()->create();
        DeviceToken::query()->create(['user_id' => $user->id, 'token' => 'tok-active', 'platform' => 'android']);

        $user->update(['is_active' => false]);
        $this->assertSame(0, $user->deviceTokens()->count());

        // Even if a row is inserted directly later, FcmChannel refuses inactive users.
        DeviceToken::query()->create(['user_id' => $user->id, 'token' => 'tok-orphan', 'platform' => 'android']);
        $task = Task::factory()->create(['assignee_id' => $user->id]);

        app(FcmChannel::class)->send($user->fresh(), new TaskAssigned($task));

        Http::assertNothingSent();
    }

    public function test_notification_via_selects_fcm_channel_only_when_configured_and_user_has_tokens(): void
    {
        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);
        $comment = TaskComment::query()->create(['task_id' => $task->id, 'user_id' => $m->id, 'body' => 'Check this']);
        $comment->setRelation('user', $m);

        $assigned = new TaskAssigned($task);
        $commented = new TaskCommented($task, $comment);
        $statusChanged = new TaskStatusChanged($task);

        // FCM disabled (phpunit default): no FcmChannel even if user has a token.
        DeviceToken::query()->create(['user_id' => $alice->id, 'token' => 'tok-1', 'platform' => 'android']);
        $this->assertSame(['database', 'mail'], $assigned->via($alice));
        $this->assertSame(['database'], $commented->via($alice));
        $this->assertSame(['database'], $statusChanged->via($alice));

        // FCM enabled, user has no tokens -> no FcmChannel.
        $this->enableFakeFirebase();
        $alice->deviceTokens()->delete();
        $this->assertSame(['database', 'mail'], $assigned->via($alice));
        $this->assertSame(['database'], $commented->via($alice));

        // FCM enabled and user has a token -> FcmChannel included for both mail and non-mail notifications.
        DeviceToken::query()->create(['user_id' => $alice->id, 'token' => 'tok-2', 'platform' => 'ios']);
        $this->assertSame(['database', 'mail', FcmChannel::class], $assigned->via($alice));
        $this->assertSame(['database', FcmChannel::class], $commented->via($alice));
        $this->assertSame(['database', FcmChannel::class], $statusChanged->via($alice));
    }

    public function test_fcm_client_caches_oauth_formats_payload_and_respects_webpush_link_scheme(): void
    {
        $this->enableFakeFirebase(base64: true, projectId: 'crm-cbbab');

        $oauthRequests = 0;
        $capturedPayloads = [];

        Http::fake(function (HttpRequest $request) use (&$oauthRequests, &$capturedPayloads) {
            if ($request->url() === 'https://oauth2.googleapis.com/token') {
                $oauthRequests++;

                return Http::response(['access_token' => 'oauth-token-1', 'expires_in' => 3600], 200);
            }

            if ($request->url() === 'https://fcm.googleapis.com/v1/projects/crm-cbbab/messages:send') {
                $capturedPayloads[] = json_decode($request->body(), true);

                return Http::response(['name' => 'projects/crm-cbbab/messages/1'], 200);
            }

            return Http::response([], 404);
        });

        $client = app(FcmClient::class);
        $this->assertTrue($client->isConfigured());

        $r1 = $client->send(
            token: 'dev-1',
            title: 'Новая задача',
            body: 'Тест',
            data: ['task_id' => 42, 'type' => 'task_assigned'],
            clickUrl: 'http://localhost:8081/#/tasks/42',
        );
        $r2 = $client->send(
            token: 'dev-2',
            title: 'Новая задача',
            body: 'Тест 2',
            data: ['task_id' => 99, 'type' => 'task_assigned'],
            clickUrl: 'https://crm.example.com/#/tasks/99',
        );

        $this->assertTrue($r1->isSent());
        $this->assertTrue($r2->isSent());
        $this->assertSame(1, $oauthRequests);
        $this->assertCount(2, $capturedPayloads);

        // Data values are strings, and http:// clickUrl omits webpush link.
        $this->assertSame('42', $capturedPayloads[0]['message']['data']['task_id']);
        $this->assertArrayNotHasKey('webpush', $capturedPayloads[0]['message']);

        // https:// clickUrl sets webpush.fcm_options.link.
        $this->assertSame('https://crm.example.com/#/tasks/99', $capturedPayloads[1]['message']['webpush']['fcm_options']['link']);
    }

    public function test_fcm_channel_deletes_unregistered_tokens_and_retries_401(): void
    {
        $this->enableFakeFirebase();

        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);

        DeviceToken::query()->create(['user_id' => $alice->id, 'token' => 'stale-token', 'platform' => 'android']);
        DeviceToken::query()->create(['user_id' => $alice->id, 'token' => 'healthy-token', 'platform' => 'web']);

        $oauthCount = 0;
        $fcmCalls = 0;

        Http::fake(function (HttpRequest $request) use (&$oauthCount, &$fcmCalls) {
            if ($request->url() === 'https://oauth2.googleapis.com/token') {
                $oauthCount++;

                return Http::response(['access_token' => 'tok-'.$oauthCount, 'expires_in' => 3600], 200);
            }

            $fcmCalls++;
            $body = json_decode($request->body(), true);
            $deviceToken = $body['message']['token'];

            if ($deviceToken === 'stale-token') {
                return Http::response([
                    'error' => [
                        'code' => 404,
                        'message' => 'Requested entity was not found.',
                        'status' => 'NOT_FOUND',
                        'details' => [
                            [
                                '@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError',
                                'errorCode' => 'UNREGISTERED',
                            ],
                        ],
                    ],
                ], 404);
            }

            // First call for healthy-token simulates expired access token (401), second succeeds.
            if ($request->header('Authorization')[0] === 'Bearer tok-1') {
                return Http::response(['error' => ['code' => 401, 'status' => 'UNAUTHENTICATED', 'message' => 'Invalid token']], 401);
            }

            return Http::response(['name' => 'projects/crm-test-project/messages/ok'], 200);
        });

        app(FcmChannel::class)->send($alice, new TaskAssigned($task));

        $this->assertSame(2, $oauthCount);
        $this->assertSame(3, $fcmCalls);
        $this->assertDatabaseMissing('device_tokens', ['token' => 'stale-token']);
        $this->assertDatabaseHas('device_tokens', ['token' => 'healthy-token']);
    }

    public function test_fcm_channel_throws_on_retryable_503_when_no_device_succeeded(): void
    {
        $this->enableFakeFirebase();

        ['manager' => $m, 'alice' => $alice] = $this->org();
        $task = Task::factory()->create(['creator_id' => $m->id, 'assignee_id' => $alice->id]);
        DeviceToken::query()->create(['user_id' => $alice->id, 'token' => 'tok-503', 'platform' => 'android']);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok-1', 'expires_in' => 3600], 200),
            'https://fcm.googleapis.com/*' => Http::response(['error' => ['code' => 503, 'status' => 'UNAVAILABLE', 'message' => 'Backend down']], 503),
        ]);

        $this->expectException(\RuntimeException::class);
        app(FcmChannel::class)->send($alice, new TaskAssigned($task));
    }
}
