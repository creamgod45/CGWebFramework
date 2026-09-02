<?php

use App\Attributes\Linker\Authorize;
use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Http\LinkerComponents\LinkerComponent;
use App\Models\User;
use App\Support\Linker\InstanceStore;
use App\Support\Linker\LinkerRegistry;
use App\Support\Linker\LinkerResponse;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Redis;

uses(RefreshDatabase::class);

final class StatefulRaceProbeLinker extends LinkerComponent
{
    public static string $alias = 'statefulRaceProbe';

    public static int $invocations = 0;

    #[Computable]
    #[Validate(['amount' => ['required', 'integer', 'min:1']])]
    public function increment(array $args): LinkerResponse
    {
        self::$invocations++;
        $this->set('count', (int) $this->get('count', 0) + $args['amount']);

        return $this->ok(['count' => $this->get('count')]);
    }

    #[Computable]
    #[Authorize('stateful-race.allowed')]
    public function restricted(array $args): LinkerResponse
    {
        self::$invocations++;

        return $this->ok();
    }
}

function statefulRacePayload(string $instance, string $method = 'increment', int $rev = 0, array $args = ['amount' => 1]): array
{
    return [
        'component' => StatefulRaceProbeLinker::$alias,
        'instance' => $instance,
        'method' => $method,
        'rev' => $rev,
        'args' => $args,
    ];
}

function statefulRaceRedisUnavailable(Throwable $exception): bool
{
    if (! $exception instanceof RedisException) {
        return false;
    }

    $message = mb_strtolower($exception->getMessage());

    foreach ([
        'connection refused',
        'connection lost',
        'connection reset by peer',
        'connection timed out',
        'getaddrinfo',
        'read error on connection',
        'server went away',
    ] as $unavailableMessage) {
        if (str_contains($message, $unavailableMessage)) {
            return true;
        }
    }

    return false;
}

function statefulRaceRedisIntegrationTestsEnabled(): bool
{
    return filter_var(getenv('LINKER_REDIS_INTEGRATION_TESTS') ?: false, FILTER_VALIDATE_BOOL);
}

function statefulRaceShouldCleanInstance(string $driver, bool $instanceCreated): bool
{
    return $driver !== 'redis' || $instanceCreated;
}

function configureStatefulRaceStore(string $driver): string
{
    $store = 'linker_race_'.$driver;

    if ($driver === 'file') {
        config(["cache.stores.{$store}" => [
            'driver' => 'file',
            'path' => storage_path('framework/cache/linker-race'),
            'lock_path' => storage_path('framework/cache/linker-race'),
        ]]);
    } else {
        $connection = config('database.redis.linker');

        if (! is_array($connection)) {
            throw new RuntimeException('Redis linker connection is not configured.');
        }

        $connection = (new ConfigurationUrlParser)->parseConfiguration($connection);

        $overrides = [
            'host' => getenv('LINKER_RACE_REDIS_HOST'),
            'username' => getenv('LINKER_RACE_REDIS_USERNAME'),
            'password' => getenv('LINKER_RACE_REDIS_PASSWORD'),
            'port' => getenv('LINKER_RACE_REDIS_PORT'),
            'database' => getenv('LINKER_RACE_REDIS_DB'),
        ];

        foreach ($overrides as $key => $value) {
            if ($value !== false) {
                $connection[$key] = in_array($key, ['port', 'database'], true) ? (int) $value : $value;
            }
        }

        config([
            'database.redis.linker_race' => $connection,
            "cache.stores.{$store}" => [
                'driver' => 'redis',
                'connection' => 'linker_race',
                'lock_connection' => 'linker_race',
            ],
        ]);
    }

    Cache::forgetDriver($store);
    config(['linker.store' => $store]);

    return $store;
}

/** @param resource $socket */
function readStatefulRaceLine($socket, int $deadlineNanoseconds): string
{
    stream_set_blocking($socket, false);
    $buffer = '';

    while (($newline = strpos($buffer, "\n")) === false) {
        $remaining = $deadlineNanoseconds - hrtime(true);

        if ($remaining <= 0) {
            throw new RuntimeException('Timed out waiting for race worker.');
        }

        $read = [$socket];
        $write = null;
        $except = null;
        $seconds = intdiv($remaining, 1_000_000_000);
        $microseconds = intdiv($remaining % 1_000_000_000, 1_000);
        $ready = stream_select($read, $write, $except, $seconds, $microseconds);

        if ($ready === false) {
            throw new RuntimeException('Unable to wait for race worker socket.');
        }

        if ($ready === 0) {
            continue;
        }

        $chunk = fread($socket, 8192);

        if ($chunk === false || ($chunk === '' && feof($socket))) {
            throw new RuntimeException('Race worker closed its socket before replying.');
        }

        $buffer .= $chunk;
    }

    return substr($buffer, 0, $newline);
}

/**
 * @param  array<int, resource>  $sockets
 * @param  list<int>  $processIds
 * @param  array<int, true>  $reaped
 */
function cleanUpStatefulRaceWorkers(array $sockets, array $processIds, array $reaped): void
{
    foreach ($sockets as $socket) {
        if (is_resource($socket)) {
            fclose($socket);
        }
    }

    foreach ($processIds as $processId) {
        if (isset($reaped[$processId])) {
            continue;
        }

        $waited = pcntl_waitpid($processId, $status, WNOHANG);

        if ($waited === 0) {
            terminateStatefulRaceWorker($processId);
        }
    }
}

function terminateStatefulRaceWorker(int $processId): void
{
    posix_kill($processId, SIGTERM);
    $deadline = hrtime(true) + 500_000_000;

    do {
        $waited = pcntl_waitpid($processId, $status, WNOHANG);

        if ($waited !== 0) {
            return;
        }

        time_nanosleep(0, 1_000_000);
    } while (hrtime(true) < $deadline);

    posix_kill($processId, SIGKILL);
    pcntl_waitpid($processId, $status);
}

function finishStatefulRaceWorker(int $processId, int $deadlineNanoseconds): int
{
    do {
        $waited = pcntl_waitpid($processId, $status, WNOHANG);

        if ($waited === $processId) {
            return $status;
        }

        if ($waited === -1) {
            throw new RuntimeException("Unable to wait for race worker {$processId}.");
        }

        time_nanosleep(0, 1_000_000);
    } while (hrtime(true) < $deadlineNanoseconds);

    terminateStatefulRaceWorker($processId);

    throw new RuntimeException("Timed out waiting for race worker {$processId} to exit after returning a result.");
}

function exitStatefulRaceWorkerWithoutInheritedShutdownHandlers(): never
{
    pcntl_exec(PHP_BINARY, ['-n', '-r', 'exit(0);']);

    exit(1);
}

/** @return array{0: list<string>, 1: int} */
function runStatefulRaceWorkers(string $store, int $userId, string $instance): array
{
    $peerSockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);

    if ($peerSockets === false) {
        throw new RuntimeException('Unable to create worker barrier sockets.');
    }

    $controlSockets = [];
    $processIds = [];
    $reaped = [];

    try {
        for ($worker = 0; $worker < 2; $worker++) {
            $control = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);

            if ($control === false) {
                throw new RuntimeException('Unable to create worker control sockets.');
            }

            $processId = pcntl_fork();

            if ($processId === -1) {
                throw new RuntimeException('Unable to fork race worker.');
            }

            if ($processId === 0) {
                fclose($control[0]);
                fclose($peerSockets[1 - $worker]);
                $peerSocket = $peerSockets[$worker];
                fwrite($control[1], "ready\n");
                readStatefulRaceLine($control[1], hrtime(true) + 5_000_000_000);

                try {
                    Cache::forgetDriver($store);

                    if (str_contains($store, 'redis')) {
                        Redis::purge('linker_race');
                    }

                    $result = InstanceStore::synchronized($userId, $instance, function () use ($userId, $instance, $peerSocket): string {
                        $record = InstanceStore::read($userId, $instance);

                        if ($record === null || $record['rev'] !== 0) {
                            return 'conflict';
                        }

                        fwrite($peerSocket, "entered\n");
                        $read = [$peerSocket];
                        $write = null;
                        $except = null;
                        $peerEntered = stream_select($read, $write, $except, 0, 250_000);

                        if ($peerEntered === 1) {
                            fread($read[0], 8192);
                        }

                        $updated = InstanceStore::update(
                            $userId,
                            $instance,
                            $record['alias'],
                            ['winner' => getmypid()],
                            1,
                        );

                        return $updated ? 'success' : 'expired';
                    });

                    fwrite($control[1], json_encode(['result' => $result])."\n");
                } catch (Throwable $exception) {
                    fwrite($control[1], json_encode([
                        'result' => 'exception',
                        'class' => $exception::class,
                        'message' => $exception->getMessage(),
                    ])."\n");
                }

                fclose($peerSocket);
                fclose($control[1]);
                exitStatefulRaceWorkerWithoutInheritedShutdownHandlers();
            }

            fclose($control[1]);
            $controlSockets[] = $control[0];
            $processIds[] = $processId;
        }

        fclose($peerSockets[0]);
        fclose($peerSockets[1]);
        $peerSockets = [];
        $deadline = hrtime(true) + 5_000_000_000;

        foreach ($controlSockets as $socket) {
            if (readStatefulRaceLine($socket, $deadline) !== 'ready') {
                throw new RuntimeException('Race worker sent an invalid ready signal.');
            }
        }

        foreach ($controlSockets as $socket) {
            if (fwrite($socket, "go\n") !== 3) {
                throw new RuntimeException('Unable to release race worker barrier.');
            }
        }

        $results = [];

        foreach ($controlSockets as $socket) {
            $payload = json_decode(readStatefulRaceLine($socket, $deadline), true, flags: JSON_THROW_ON_ERROR);

            if ($payload['result'] === 'exception') {
                throw new RuntimeException($payload['class'].': '.$payload['message']);
            }

            $results[] = $payload['result'];
        }

        $reapDeadline = hrtime(true) + 10_000_000_000;

        foreach ($processIds as $processId) {
            $status = finishStatefulRaceWorker($processId, $reapDeadline);
            $reaped[$processId] = true;

            if (! pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) {
                throw new RuntimeException("Race worker {$processId} exited abnormally.");
            }
        }

        sort($results);

        return [$results, (int) InstanceStore::read($userId, $instance)['rev']];
    } finally {
        cleanUpStatefulRaceWorkers([...$peerSockets, ...$controlSockets], $processIds, $reaped);
    }
}

function statefulRaceLeaseSurvivesFormerTtl(string $store, int $userId, string $instance): bool
{
    $control = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);

    if ($control === false) {
        throw new RuntimeException('Unable to create lease worker sockets.');
    }

    $processId = pcntl_fork();

    if ($processId === -1) {
        fclose($control[0]);
        fclose($control[1]);

        throw new RuntimeException('Unable to fork lease worker.');
    }

    if ($processId === 0) {
        fclose($control[0]);

        try {
            Cache::forgetDriver($store);

            if (str_contains($store, 'redis')) {
                Redis::purge('linker_race');
            }

            InstanceStore::synchronized($userId, $instance, function () use ($control): void {
                fwrite($control[1], "entered\n");
                readStatefulRaceLine($control[1], hrtime(true) + 5_000_000_000);
            });

            fwrite($control[1], "released\n");
        } catch (Throwable $exception) {
            fwrite($control[1], json_encode([
                'class' => $exception::class,
                'message' => $exception->getMessage(),
            ])."\n");
        }

        fclose($control[1]);
        exitStatefulRaceWorkerWithoutInheritedShutdownHandlers();
    }

    fclose($control[1]);
    $reaped = [];

    try {
        $deadline = hrtime(true) + 5_000_000_000;

        if (readStatefulRaceLine($control[0], $deadline) !== 'entered') {
            throw new RuntimeException('Lease worker did not acquire its lock.');
        }

        $read = [$control[0]];
        $write = null;
        $except = null;

        if (stream_select($read, $write, $except, 1, 200_000) !== 0) {
            throw new RuntimeException('Lease worker exited before former lock TTL elapsed.');
        }

        Cache::forgetDriver($store);

        if (str_contains($store, 'redis')) {
            Redis::purge('linker_race');
        }

        $formerTtlContender = Cache::store($store)->lock(InstanceStore::lockName($userId, $instance), 1);
        $acquiredAfterFormerTtl = $formerTtlContender->get();

        if ($acquiredAfterFormerTtl) {
            $formerTtlContender->release();
        }

        fwrite($control[0], "release\n");

        if (readStatefulRaceLine($control[0], $deadline) !== 'released') {
            throw new RuntimeException('Lease worker did not release its lock.');
        }

        $status = finishStatefulRaceWorker($processId, hrtime(true) + 10_000_000_000);
        $reaped[$processId] = true;

        if (! pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) {
            throw new RuntimeException("Lease worker {$processId} exited abnormally.");
        }

        return ! $acquiredAfterFormerTtl;
    } finally {
        if (is_resource($control[0])) {
            @fwrite($control[0], "release\n");
        }

        cleanUpStatefulRaceWorkers([$control[0]], [$processId], $reaped);
    }
}

beforeEach(function () {
    config([
        'cache.default' => 'array',
        'linker.store' => null,
        'linker.stateful.lock_safety_seconds' => 5,
        'linker.stateful.lock_wait_seconds' => 0,
        'linker.stateful.idle_minutes' => 30,
        'linker.stateful.renew_interval_seconds' => 90,
        'linker.stateful.max_lifetime_minutes' => 480,
        'linker.strict.referer' => false,
    ]);

    Cache::store()->clear();
    StatefulRaceProbeLinker::$invocations = 0;
    LinkerRegistry::flush();
    LinkerRegistry::register(StatefulRaceProbeLinker::$alias, StatefulRaceProbeLinker::class);
    Gate::define('stateful-race.allowed', fn (): bool => false);
});

afterEach(function () {
    $this->travelBack();
    LinkerRegistry::flush();
});

it('returns one success and one conflict for the same supplied revision', function () {
    $user = User::factory()->create();
    $instance = 'c558a58a-c28a-4f8b-af2a-b40db07904e4';
    InstanceStore::create($user->id, $instance, StatefulRaceProbeLinker::$alias, ['count' => 0], 0);

    $winner = $this->actingAs($user)->postJson(route('linker.call'), statefulRacePayload($instance, args: ['amount' => 4]));
    $stale = $this->postJson(route('linker.call'), statefulRacePayload($instance, args: ['amount' => 9]));
    $record = InstanceStore::read($user->id, $instance);

    $winner->assertOk()->assertJsonPath('ok', true)->assertJsonPath('rev', 1);
    $stale->assertConflict()->assertJsonPath('kind', LinkerResponse::KIND_CONFLICT)->assertJsonPath('rev', 1);
    expect($record['state'])->toBe(['count' => 4])
        ->and($record['rev'])->toBe(1)
        ->and(StatefulRaceProbeLinker::$invocations)->toBe(1);
});

it('uses separate lock keys for different users and instances', function () {
    expect(InstanceStore::lockName(7, 'instance-a'))->not->toBe(InstanceStore::lockName(7, 'instance-b'))
        ->and(InstanceStore::lockName(7, 'instance-a'))->not->toBe(InstanceStore::lockName(8, 'instance-a'));

    $held = Cache::store()->lock(InstanceStore::lockName(7, 'instance-a'), 10);
    expect($held->get())->toBeTrue();

    try {
        expect(InstanceStore::synchronized(7, 'instance-b', fn (): string => 'independent'))->toBe('independent');
        InstanceStore::synchronized(7, 'instance-a', fn (): null => null);
    } finally {
        $held->release();
    }
})->throws(LockTimeoutException::class);

it('returns service without dispatch when lock wait times out', function () {
    $user = User::factory()->create();
    $instance = '63f00cf2-7d27-4141-999c-2498811f7596';
    InstanceStore::create($user->id, $instance, StatefulRaceProbeLinker::$alias, ['count' => 0], 0);
    $held = Cache::store()->lock(InstanceStore::lockName($user->id, $instance), 10);
    expect($held->get())->toBeTrue();

    try {
        $response = $this->actingAs($user)->postJson(route('linker.call'), statefulRacePayload($instance));
    } finally {
        $held->release();
    }

    $response->assertOk()
        ->assertJsonPath('ok', false)
        ->assertJsonPath('kind', LinkerResponse::KIND_SERVICE)
        ->assertJsonPath('message', __('linker.busy'))
        ->assertJsonPath('rev', 0);
    expect(StatefulRaceProbeLinker::$invocations)->toBe(0)
        ->and(InstanceStore::read($user->id, $instance)['rev'])->toBe(0);
});

it('releases the instance lock when the callback throws', function () {
    expect(function (): void {
        InstanceStore::synchronized(7, 'exception-release', function (): never {
            throw new RuntimeException('dispatch failed');
        });
    })->toThrow(RuntimeException::class, 'dispatch failed');

    expect(InstanceStore::synchronized(7, 'exception-release', fn (): string => 'released'))->toBe('released');
});

it('fails clearly when the configured store does not support atomic locks', function () {
    config(['linker.store' => 'storage']);
    Cache::forgetDriver('storage');

    expect(fn () => InstanceStore::synchronized(7, 'unsupported-store', fn (): null => null))
        ->toThrow(RuntimeException::class, 'Linker cache store [storage] does not support atomic locks.');
});

it('covers the shortest configured dispatchable lifetime without using the absolute maximum', function () {
    config([
        'linker.stateful.idle_minutes' => 30,
        'linker.stateful.max_lifetime_minutes' => 480,
        'linker.stateful.lock_safety_seconds' => 60,
    ]);

    expect(InstanceStore::lockLeaseSeconds())->toBe(1860);

    config([
        'linker.stateful.idle_minutes' => 600,
        'linker.stateful.max_lifetime_minutes' => 480,
    ]);

    expect(InstanceStore::lockLeaseSeconds())->toBe(28860);
});

it('covers persisted longer metadata after lifetime configuration is reduced', function (string $driver, int $userId) {
    if ($driver === 'redis' && ! statefulRaceRedisIntegrationTestsEnabled()) {
        $this->markTestSkipped('Redis integration disabled; set LINKER_REDIS_INTEGRATION_TESTS=true to run it explicitly.');
    }

    $store = configureStatefulRaceStore($driver);
    config([
        'linker.stateful.idle_minutes' => 30,
        'linker.stateful.max_lifetime_minutes' => 30,
        'linker.stateful.lock_safety_seconds' => 60,
    ]);
    $repository = Cache::store($store);
    $availabilityKey = "linker-old-lifetime:availability:{$driver}:".getmypid();
    $instance = "old-lifetime-{$driver}-".getmypid();
    $instanceCreated = false;

    try {
        if ($driver === 'redis') {
            try {
                $repository->put($availabilityKey, 'available', 10);

                if ($repository->pull($availabilityKey) !== 'available') {
                    throw new RuntimeException('Redis old-lifetime store failed its write/read probe.');
                }
            } catch (Throwable $exception) {
                if (! statefulRaceRedisUnavailable($exception)) {
                    throw $exception;
                }

                $this->markTestSkipped('Redis old-lifetime store unavailable: '.$exception->getMessage());
            }
        }

        $now = now()->timestamp;
        $instanceCreated = $repository->put("linker:{$userId}:{$instance}", [
            'alias' => StatefulRaceProbeLinker::$alias,
            'state' => [],
            'rev' => 8,
            'created_at' => $now - 60,
            'renewed_at' => $now - 60,
            'expires_at' => $now + 7200,
            'absolute_expires_at' => $now + 10800,
        ], 10800);

        if (! $instanceCreated) {
            throw new RuntimeException('Unable to create old-lifetime race record.');
        }

        $leaseSeconds = InstanceStore::lockLeaseSeconds($userId, $instance);

        expect($leaseSeconds)->toBe(7260);
    } finally {
        if (statefulRaceShouldCleanInstance($driver, $instanceCreated)) {
            InstanceStore::forget($userId, $instance);
        }

        if ($driver !== 'redis') {
            $repository->forget($availabilityKey);
        }
    }
})->with([
    'file' => ['file', 991201],
    'redis' => ['redis', 991202],
]);

it('keeps enough lease when validation renewal extends metadata during lock wait', function () {
    $this->travelTo('2026-09-01 00:00:00 UTC');
    config([
        'linker.stateful.idle_minutes' => 30,
        'linker.stateful.lock_safety_seconds' => 5,
    ]);
    InstanceStore::create(7, 'renewed-while-waiting', StatefulRaceProbeLinker::$alias, [], 4);
    $leaseCalculatedBeforeRenewal = InstanceStore::lockLeaseSeconds();
    $this->travelTo('2026-09-01 00:01:30 UTC');

    $record = InstanceStore::renew(7, 'renewed-while-waiting');

    expect($record['expires_at'] - now()->timestamp)->toBe(1800)
        ->and($leaseCalculatedBeforeRenewal)->toBe(1805);
});

it('keeps enough lease when legacy metadata normalizes during lock wait', function () {
    $this->travelTo('2026-09-01 00:00:00 UTC');
    config([
        'linker.stateful.idle_minutes' => 30,
        'linker.stateful.lock_safety_seconds' => 5,
    ]);
    Cache::store()->put('linker:7:legacy-while-waiting', [
        'alias' => StatefulRaceProbeLinker::$alias,
        'state' => [],
        'rev' => 2,
    ], now()->addHour());
    $leaseCalculatedBeforeNormalization = InstanceStore::lockLeaseSeconds();

    $record = InstanceStore::read(7, 'legacy-while-waiting');

    expect($record['expires_at'] - now()->timestamp)->toBe(1800)
        ->and($leaseCalculatedBeforeNormalization)->toBe(1805);
});

it('renews validation failures without incrementing revision', function () {
    $this->travelTo('2026-09-01 00:00:00 UTC');
    $user = User::factory()->create();
    $instance = '8404fc5c-6734-4448-9373-8dedbd4ad335';
    InstanceStore::create($user->id, $instance, StatefulRaceProbeLinker::$alias, ['count' => 2], 5);
    $this->travelTo('2026-09-01 00:01:30 UTC');

    $response = $this->actingAs($user)->postJson(route('linker.call'), statefulRacePayload($instance, rev: 5, args: []));
    $record = InstanceStore::read($user->id, $instance);

    $response->assertOk()->assertJsonPath('kind', LinkerResponse::KIND_VALIDATION)->assertJsonPath('rev', 5);
    expect($record['state'])->toBe(['count' => 2])
        ->and($record['rev'])->toBe(5)
        ->and($record['renewed_at'])->toBe(1788220890);
});

it('does not renew policy or unknown method failures', function (string $method, string $instance) {
    $this->travelTo('2026-09-01 00:00:00 UTC');
    $user = User::factory()->create();
    InstanceStore::create($user->id, $instance, StatefulRaceProbeLinker::$alias, [], 3);
    $this->travelTo('2026-09-01 00:01:30 UTC');

    $response = $this->actingAs($user)->postJson(route('linker.call'), statefulRacePayload($instance, $method, 3, []));
    $record = InstanceStore::read($user->id, $instance);

    $response->assertOk()->assertJsonPath('kind', LinkerResponse::KIND_POLICY)->assertJsonPath('rev', 3);
    expect($record['renewed_at'])->toBe(1788220800)
        ->and($record['expires_at'])->toBe(1788222600);
})->with([
    'policy' => ['restricted', 'b658db88-1a5e-4b31-b1d0-4dfad55b333e'],
    'unknown method' => ['missingMethod', 'd82c8df4-a2ae-42d6-87d2-d39de42f8db2'],
]);

it('atomically advances one revision across processes using the :store cache store', function (string $driver, int $userId) {
    if ($driver === 'redis' && ! statefulRaceRedisIntegrationTestsEnabled()) {
        $this->markTestSkipped('Redis integration disabled; set LINKER_REDIS_INTEGRATION_TESTS=true to run it explicitly.');
    }

    if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
        $this->markTestSkipped('pcntl or posix is unavailable.');
    }

    $store = configureStatefulRaceStore($driver);
    config(['linker.stateful.lock_wait_seconds' => 2]);
    $repository = Cache::store($store);
    $availabilityKey = "linker-race:availability:{$driver}:".getmypid();
    $instance = "race-{$driver}-".getmypid();
    $instanceCreated = false;

    try {
        if ($driver === 'redis') {
            try {
                $repository->put($availabilityKey, 'available', 10);

                if ($repository->pull($availabilityKey) !== 'available') {
                    throw new RuntimeException('Redis race store failed its write/read probe.');
                }
            } catch (Throwable $exception) {
                if (! statefulRaceRedisUnavailable($exception)) {
                    throw $exception;
                }

                $this->markTestSkipped('Redis race store unavailable: '.$exception->getMessage());
            }
        }

        $instanceCreated = InstanceStore::create($userId, $instance, StatefulRaceProbeLinker::$alias, [], 0);

        expect($instanceCreated)->toBeTrue();

        [$results, $revision] = runStatefulRaceWorkers($store, $userId, $instance);
        $record = InstanceStore::read($userId, $instance);

        expect($results)->toBe(['conflict', 'success'])
            ->and($revision)->toBe(1)
            ->and($record['state'])->toHaveKey('winner');
    } finally {
        if (statefulRaceShouldCleanInstance($driver, $instanceCreated)) {
            InstanceStore::forget($userId, $instance);
        }

        if ($driver !== 'redis') {
            $repository->forget($availabilityKey);
        }
    }
})->with([
    'file' => ['file', 991001],
    'redis' => ['redis', 991002],
]);

it('fails after terminating and reaping a worker stuck after returning its result', function () {
    if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
        $this->markTestSkipped('pcntl or posix is unavailable.');
    }

    $control = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);

    if ($control === false) {
        throw new RuntimeException('Unable to create stuck worker sockets.');
    }

    $processId = pcntl_fork();

    if ($processId === -1) {
        fclose($control[0]);
        fclose($control[1]);

        throw new RuntimeException('Unable to fork stuck worker.');
    }

    if ($processId === 0) {
        fclose($control[0]);
        fwrite($control[1], "valid-result\n");
        readStatefulRaceLine($control[1], hrtime(true) + 30_000_000_000);
        exit(0);
    }

    fclose($control[1]);
    $reaped = [];

    try {
        expect(readStatefulRaceLine($control[0], hrtime(true) + 1_000_000_000))->toBe('valid-result')
            ->and(fn () => finishStatefulRaceWorker($processId, hrtime(true) + 50_000_000))
            ->toThrow(RuntimeException::class, "Timed out waiting for race worker {$processId} to exit after returning a result.");
        $reaped[$processId] = true;

        expect(pcntl_waitpid($processId, $status, WNOHANG))->toBe(-1);
    } finally {
        cleanUpStatefulRaceWorkers([$control[0]], [$processId], $reaped);
    }
});

it('keeps the lock after the obsolete fixed lease expires', function (string $driver, int $userId) {
    if ($driver === 'redis' && ! statefulRaceRedisIntegrationTestsEnabled()) {
        $this->markTestSkipped('Redis integration disabled; set LINKER_REDIS_INTEGRATION_TESTS=true to run it explicitly.');
    }

    if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
        $this->markTestSkipped('pcntl or posix is unavailable.');
    }

    $store = configureStatefulRaceStore($driver);
    config([
        'linker.stateful.lock_seconds' => 1,
        'linker.stateful.lock_safety_seconds' => 1,
        'linker.stateful.max_lifetime_minutes' => 1,
    ]);
    $repository = Cache::store($store);
    $availabilityKey = "linker-lease:availability:{$driver}:".getmypid();
    $instance = "lease-{$driver}-".getmypid();
    $instanceCreated = false;

    try {
        if ($driver === 'redis') {
            try {
                $repository->put($availabilityKey, 'available', 10);

                if ($repository->pull($availabilityKey) !== 'available') {
                    throw new RuntimeException('Redis lease store failed its write/read probe.');
                }
            } catch (Throwable $exception) {
                if (! statefulRaceRedisUnavailable($exception)) {
                    throw $exception;
                }

                $this->markTestSkipped('Redis lease store unavailable: '.$exception->getMessage());
            }
        }

        $now = now()->timestamp;
        $instanceCreated = $repository->put("linker:{$userId}:{$instance}", [
            'alias' => StatefulRaceProbeLinker::$alias,
            'state' => [],
            'rev' => 0,
            'created_at' => $now,
            'renewed_at' => $now,
            'expires_at' => $now + 2,
            'absolute_expires_at' => $now + 60,
        ], 60);

        if (! $instanceCreated) {
            throw new RuntimeException('Unable to create lease race record.');
        }

        $held = statefulRaceLeaseSurvivesFormerTtl($store, $userId, $instance);

        expect($held)->toBeTrue();
    } finally {
        if (statefulRaceShouldCleanInstance($driver, $instanceCreated)) {
            InstanceStore::forget($userId, $instance);
        }

        if ($driver !== 'redis') {
            $repository->forget($availabilityKey);
        }
    }
})->with([
    'file' => ['file', 991101],
    'redis' => ['redis', 991102],
]);

it('does not reconnect to Redis cleanup when no instance was created', function () {
    expect(statefulRaceShouldCleanInstance('redis', false))->toBeFalse()
        ->and(statefulRaceShouldCleanInstance('redis', true))->toBeTrue()
        ->and(statefulRaceShouldCleanInstance('file', false))->toBeTrue();
});

it('inherits the project linker Redis credentials and connection options', function () {
    $environmentKeys = [
        'LINKER_RACE_REDIS_HOST',
        'LINKER_RACE_REDIS_USERNAME',
        'LINKER_RACE_REDIS_PASSWORD',
        'LINKER_RACE_REDIS_PORT',
        'LINKER_RACE_REDIS_DB',
    ];
    $originalEnvironment = [];
    $originalConnection = config('database.redis.linker');
    $originalRaceConnection = config('database.redis.linker_race');
    $originalRaceStore = config('cache.stores.linker_race_redis');

    foreach ($environmentKeys as $key) {
        $originalEnvironment[$key] = getenv($key);
        putenv($key);
    }

    try {
        config(['database.redis.linker' => [
            'url' => 'redis://configured.example.test',
            'host' => 'configured.example.test',
            'username' => 'configured-user',
            'password' => 'configured-password',
            'port' => 6380,
            'database' => 12,
            'max_retries' => 7,
            'backoff_algorithm' => 'constant',
            'backoff_base' => 25,
            'backoff_cap' => 50,
        ]]);
        $expectedConnection = (new ConfigurationUrlParser)->parseConfiguration(config('database.redis.linker'));

        configureStatefulRaceStore('redis');
        $raceConnection = config('database.redis.linker_race');

        expect($raceConnection)->toBe($expectedConnection);
    } finally {
        config([
            'database.redis.linker' => $originalConnection,
            'database.redis.linker_race' => $originalRaceConnection,
            'cache.stores.linker_race_redis' => $originalRaceStore,
            'linker.store' => null,
        ]);
        Cache::forgetDriver('linker_race_redis');

        foreach ($originalEnvironment as $key => $value) {
            putenv($value === false ? $key : "{$key}={$value}");
        }
    }
});

it('applies explicit Redis race overrides after parsing an inherited URL', function () {
    $overrides = [
        'LINKER_RACE_REDIS_HOST' => 'override-host.example.test',
        'LINKER_RACE_REDIS_USERNAME' => 'override-user',
        'LINKER_RACE_REDIS_PASSWORD' => 'override-password',
        'LINKER_RACE_REDIS_PORT' => '6397',
        'LINKER_RACE_REDIS_DB' => '15',
    ];
    $originalEnvironment = [];
    $originalConnection = config('database.redis.linker');
    $originalRaceConnection = config('database.redis.linker_race');
    $originalRaceStore = config('cache.stores.linker_race_redis');

    foreach ($overrides as $key => $value) {
        $originalEnvironment[$key] = getenv($key);
        putenv("{$key}={$value}");
    }

    try {
        config(['database.redis.linker' => [
            'url' => 'redis://url-user:url-password@url-host.example.test:6381/11?read_timeout=2',
            'host' => 'configured-host.example.test',
            'username' => 'configured-user',
            'password' => 'configured-password',
            'port' => 6380,
            'database' => 12,
            'max_retries' => 7,
        ]]);

        configureStatefulRaceStore('redis');
        $raceConnection = config('database.redis.linker_race');

        expect($raceConnection)->not->toHaveKey('url')
            ->and($raceConnection)->toMatchArray([
                'driver' => 'tcp',
                'host' => 'override-host.example.test',
                'username' => 'override-user',
                'password' => 'override-password',
                'port' => 6397,
                'database' => 15,
                'read_timeout' => 2,
                'max_retries' => 7,
            ]);
    } finally {
        config([
            'database.redis.linker' => $originalConnection,
            'database.redis.linker_race' => $originalRaceConnection,
            'cache.stores.linker_race_redis' => $originalRaceStore,
            'linker.store' => null,
        ]);
        Cache::forgetDriver('linker_race_redis');

        foreach ($originalEnvironment as $key => $value) {
            putenv($value === false ? $key : "{$key}={$value}");
        }
    }
});

it('only skips Redis for network availability failures', function () {
    expect(statefulRaceRedisUnavailable(new RuntimeException('readback mismatch')))->toBeFalse()
        ->and(statefulRaceRedisUnavailable(new RedisException('NOAUTH Authentication required.')))->toBeFalse()
        ->and(statefulRaceRedisUnavailable(new RedisException('WRONGPASS invalid username-password pair')))->toBeFalse()
        ->and(statefulRaceRedisUnavailable(new RedisException('Connection refused')))->toBeTrue();
});
