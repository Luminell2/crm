<?php

namespace Tests\Feature;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Services\TaskWorkflow;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PDO;
use Tests\TestCase;

/**
 * Verifies real PostgreSQL row-level locking (`SELECT ... FOR UPDATE`) in TaskWorkflow::accept.
 * SQLite's in-memory database ignores `lockForUpdate()`, so this suite runs against a dedicated
 * PostgreSQL test database configured via `PGSQL_TEST_*` environment variables.
 */
class PostgresConcurrencyTest extends TestCase
{
    /** @var array{host: string, port: string, database: string, username: string, password: string} */
    private array $pgConfig = [];

    protected function setUp(): void
    {
        parent::setUp();

        $database = (string) (getenv('PGSQL_TEST_DATABASE') ?: '');
        if ($database === '') {
            $this->markTestSkipped('Set PGSQL_TEST_DATABASE to run PostgreSQL concurrency tests.');
        }

        $this->assertStringContainsString(
            'test',
            strtolower($database),
            'PGSQL_TEST_DATABASE must contain "test" to protect non-test databases.',
        );

        $this->pgConfig = [
            'host' => (string) (getenv('PGSQL_TEST_HOST') ?: '127.0.0.1'),
            'port' => (string) (getenv('PGSQL_TEST_PORT') ?: '5432'),
            'database' => $database,
            'username' => (string) (getenv('PGSQL_TEST_USERNAME') ?: 'crm'),
            'password' => (string) (getenv('PGSQL_TEST_PASSWORD') ?: 'secret'),
        ];

        config([
            'database.connections.pgsql_test' => [
                'driver' => 'pgsql',
                'host' => $this->pgConfig['host'],
                'port' => $this->pgConfig['port'],
                'database' => $this->pgConfig['database'],
                'username' => $this->pgConfig['username'],
                'password' => $this->pgConfig['password'],
                'charset' => 'utf8',
                'prefix' => '',
                'schema' => 'public',
                'sslmode' => 'prefer',
            ],
            'database.default' => 'pgsql_test',
            'queue.default' => 'sync',
            'mail.default' => 'array',
            'services.fcm.enabled' => false,
        ]);

        DB::setDefaultConnection('pgsql_test');
        DB::purge('pgsql_test');
        DB::reconnect('pgsql_test');

        Artisan::call('migrate:fresh', ['--database' => 'pgsql_test', '--force' => true]);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        if ($this->pgConfig !== []) {
            DB::disconnect('pgsql_test');
            DB::purge('pgsql_test');
            config(['database.default' => 'sqlite']);
            DB::setDefaultConnection('sqlite');
        }

        parent::tearDown();
    }

    public function test_lock_for_update_blocks_concurrent_accept_until_commit_and_rejects_loser(): void
    {
        ['manager' => $manager, 'alice' => $alice, 'bob' => $bob, 'team' => $team] = $this->seedSharedScenario();
        $task = Task::create([
            'title' => 'Конкурентная задача (lock check)',
            'creator_id' => $manager->id,
            'team_id' => $team->id,
            'priority' => TaskPriority::High,
            'status' => TaskStatus::New,
            'due_at' => now()->addDay(),
        ]);

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            $this->pgConfig['host'],
            $this->pgConfig['port'],
            $this->pgConfig['database'],
        );
        $holder = new PDO($dsn, $this->pgConfig['username'], $this->pgConfig['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $holder->beginTransaction();
        $lockStmt = $holder->prepare('SELECT id FROM tasks WHERE id = ? FOR UPDATE');
        $lockStmt->execute([$task->id]);
        $lockStmt->fetch();

        $child = $this->spawnAcceptWorker($task->id, $bob->id);

        try {
            // Query pg_stat_activity outside $holder's open transaction: PG 17 caches stats snapshots per transaction.
            $blocked = false;
            $deadline = microtime(true) + 5.0;
            while (microtime(true) < $deadline) {
                $row = DB::connection('pgsql_test')->selectOne(
                    "SELECT count(*) AS cnt FROM pg_stat_activity
                     WHERE datname = current_database()
                       AND wait_event_type = 'Lock'
                       AND query ILIKE '%for update%'",
                );
                if ((int) ($row->cnt ?? 0) > 0) {
                    $blocked = true;
                    break;
                }
                usleep(20_000);
            }
            $this->assertTrue($blocked, 'Expected PostgreSQL pg_stat_activity to show worker blocked on Lock.');

            usleep(200_000);
            $status = proc_get_status($child['proc']);
            $this->assertTrue($status['running'], 'Expected lockForUpdate() to block concurrent accept() until commit.');

            $updateStmt = $holder->prepare(
                "UPDATE tasks SET assignee_id = ?, status = 'in_progress', accepted_at = NOW(), updated_at = NOW() WHERE id = ?",
            );
            $updateStmt->execute([$alice->id, $task->id]);
            $holder->commit();

            $result = $this->collectWorker($child);
        } finally {
            if ($holder->inTransaction()) {
                $holder->rollBack();
            }
        }

        $this->assertFalse($result['ok'], 'Second worker should lose after Alice commits.');
        $this->assertSame('Задачу уже взял другой сотрудник.', $result['error']);
        $this->assertGreaterThanOrEqual(180, $result['elapsed_ms']);

        $fresh = $task->fresh();
        $this->assertSame($alice->id, $fresh->assignee_id);
        $this->assertSame(TaskStatus::InProgress, $fresh->status);
    }

    public function test_two_simultaneous_accept_processes_let_only_one_employee_win(): void
    {
        ['manager' => $manager, 'alice' => $alice, 'bob' => $bob, 'team' => $team] = $this->seedSharedScenario();
        $task = Task::create([
            'title' => 'Одновременный старт двух исполнителей',
            'creator_id' => $manager->id,
            'team_id' => $team->id,
            'priority' => TaskPriority::Urgent,
            'status' => TaskStatus::New,
            'due_at' => now()->addDay(),
        ]);

        $startAt = microtime(true) + 0.35;
        $pAlice = $this->spawnAcceptWorker($task->id, $alice->id, $startAt);
        $pBob = $this->spawnAcceptWorker($task->id, $bob->id, $startAt);

        $rAlice = $this->collectWorker($pAlice);
        $rBob = $this->collectWorker($pBob);

        $winners = array_values(array_filter([$rAlice, $rBob], fn (array $r) => $r['ok'] === true));
        $losers = array_values(array_filter([$rAlice, $rBob], fn (array $r) => $r['ok'] === false));

        $this->assertCount(1, $winners, json_encode([$rAlice, $rBob], JSON_UNESCAPED_UNICODE));
        $this->assertCount(1, $losers, json_encode([$rAlice, $rBob], JSON_UNESCAPED_UNICODE));
        $this->assertSame('Задачу уже взял другой сотрудник.', $losers[0]['error']);

        $fresh = $task->fresh();
        $this->assertSame($winners[0]['assignee_id'], $fresh->assignee_id);
        $this->assertContains($fresh->assignee_id, [$alice->id, $bob->id]);
        $this->assertSame(TaskStatus::InProgress, $fresh->status);
    }

    /** @return array{manager: User, alice: User, bob: User, team: Team} */
    private function seedSharedScenario(): array
    {
        $manager = User::factory()->manager()->create();
        $alice = User::factory()->create(['manager_id' => $manager->id]);
        $bob = User::factory()->create(['manager_id' => $manager->id]);
        $team = Team::create(['name' => 'Команда теста гонки', 'lead_id' => $manager->id]);
        $team->members()->sync([$alice->id, $bob->id]);

        return compact('manager', 'alice', 'bob', 'team');
    }

    /** @return array{proc: resource, pipes: array<int, resource>} */
    private function spawnAcceptWorker(int $taskId, int $userId, float $startAt = 0.0): array
    {
        $workerScript = <<<'PHP'
require getenv('CRM_BASE_PATH') . '/vendor/autoload.php';
$app = require getenv('CRM_BASE_PATH') . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config([
    'database.connections.pgsql_test' => [
        'driver' => 'pgsql',
        'host' => getenv('CRM_PG_HOST'),
        'port' => getenv('CRM_PG_PORT'),
        'database' => getenv('CRM_PG_DB'),
        'username' => getenv('CRM_PG_USER'),
        'password' => getenv('CRM_PG_PASS'),
        'charset' => 'utf8',
        'prefix' => '',
        'schema' => 'public',
        'sslmode' => 'prefer',
    ],
    'database.default' => 'pgsql_test',
    'queue.default' => 'sync',
    'mail.default' => 'array',
    'services.fcm.enabled' => false,
]);
Illuminate\Support\Facades\DB::setDefaultConnection('pgsql_test');
Illuminate\Support\Facades\DB::purge('pgsql_test');
Illuminate\Support\Facades\DB::reconnect('pgsql_test');

$startAt = (float) getenv('CRM_START_AT');
if ($startAt > 0.0) {
    while (microtime(true) < $startAt) {
        usleep(1000);
    }
}

$t0 = hrtime(true);
try {
    $task = App\Models\Task::findOrFail((int) getenv('CRM_TASK_ID'));
    $user = App\Models\User::findOrFail((int) getenv('CRM_USER_ID'));
    $accepted = app(App\Services\TaskWorkflow::class)->accept($task, $user);
    $ms = (int) round((hrtime(true) - $t0) / 1e6);
    echo json_encode(['ok' => true, 'assignee_id' => $accepted->assignee_id, 'error' => null, 'elapsed_ms' => $ms], JSON_UNESCAPED_UNICODE);
} catch (Illuminate\Validation\ValidationException $e) {
    $ms = (int) round((hrtime(true) - $t0) / 1e6);
    $msg = Illuminate\Support\Arr::flatten($e->errors())[0] ?? $e->getMessage();
    echo json_encode(['ok' => false, 'assignee_id' => null, 'error' => $msg, 'elapsed_ms' => $ms], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $ms = (int) round((hrtime(true) - $t0) / 1e6);
    echo json_encode(['ok' => false, 'assignee_id' => null, 'error' => $e::class.': '.$e->getMessage(), 'elapsed_ms' => $ms], JSON_UNESCAPED_UNICODE);
}
PHP;

        $cmd = [PHP_BINARY, '-r', 'eval(base64_decode(getenv("CRM_WORKER_B64")));'];
        $env = array_merge(getenv(), [
            'CRM_BASE_PATH' => base_path(),
            'CRM_PG_HOST' => $this->pgConfig['host'],
            'CRM_PG_PORT' => $this->pgConfig['port'],
            'CRM_PG_DB' => $this->pgConfig['database'],
            'CRM_PG_USER' => $this->pgConfig['username'],
            'CRM_PG_PASS' => $this->pgConfig['password'],
            'CRM_TASK_ID' => (string) $taskId,
            'CRM_USER_ID' => (string) $userId,
            'CRM_START_AT' => sprintf('%.6F', $startAt),
            'CRM_WORKER_B64' => base64_encode($workerScript),
        ]);

        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        $this->assertIsResource($proc);
        fclose($pipes[0]);

        return compact('proc', 'pipes');
    }

    /** @param array{proc: resource, pipes: array<int, resource>} $child
     *  @return array{ok: bool, assignee_id: ?int, error: ?string, elapsed_ms: int} */
    private function collectWorker(array $child): array
    {
        $stdout = stream_get_contents($child['pipes'][1]);
        $stderr = stream_get_contents($child['pipes'][2]);
        fclose($child['pipes'][1]);
        fclose($child['pipes'][2]);
        $exit = proc_close($child['proc']);

        $this->assertSame(0, $exit, "Worker exited with {$exit}: {$stderr} | stdout={$stdout}");
        $decoded = json_decode((string) $stdout, true);
        $this->assertIsArray($decoded, "Invalid worker JSON: {$stdout} | stderr={$stderr}");

        return $decoded;
    }
}
