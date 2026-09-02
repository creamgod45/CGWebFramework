<?php

use App\Attributes\Linker\Authorize;
use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Http\LinkerComponents\LinkerComponent;
use App\Models\User;
use App\Support\Linker\InstanceStore;
use App\Support\Linker\LinkerRegistry;
use App\Support\Linker\LinkerResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

final class LifetimeValidationProbeLinker extends LinkerComponent
{
    public static string $alias = 'lifetimeValidationProbe';

    public static ?Closure $duringSubmit = null;

    public static ?Closure $duringValidation = null;

    #[Computable]
    #[Authorize('lifetime.validate')]
    #[Validate(['value' => ['required', 'string', 'lifetime_probe']])]
    public function submit(array $args): LinkerResponse
    {
        if (self::$duringSubmit !== null) {
            (self::$duringSubmit)();
        }

        return $this->ok($args);
    }
}

function linkerRedisConnectionUnavailable(Throwable $exception): bool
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

function linkerRedisIntegrationTestsEnabled(): bool
{
    return filter_var(getenv('LINKER_REDIS_INTEGRATION_TESTS') ?: false, FILTER_VALIDATE_BOOL);
}

beforeEach(function () {
    config([
        'cache.default' => 'array',
        'linker.store' => null,
        'linker.stateful.idle_minutes' => 30,
        'linker.stateful.renew_interval_seconds' => 90,
        'linker.stateful.max_lifetime_minutes' => 480,
        'linker.strict.referer' => false,
    ]);

    Cache::store()->clear();
    Carbon::setTestNow('2026-09-01 00:00:00 UTC');
    LifetimeValidationProbeLinker::$duringSubmit = null;
    LifetimeValidationProbeLinker::$duringValidation = null;
    LinkerRegistry::flush();
    LinkerRegistry::register('lifetimeValidationProbe', LifetimeValidationProbeLinker::class);
    Gate::define('lifetime.validate', fn (User $user): bool => $user->email === 'allowed@example.test');
    Validator::extend('lifetime_probe', function (): bool {
        if (LifetimeValidationProbeLinker::$duringValidation === null) {
            return true;
        }

        (LifetimeValidationProbeLinker::$duringValidation)();

        return false;
    });
});

afterEach(function () {
    Carbon::setTestNow();
    LinkerRegistry::flush();
});

it('adds lifecycle metadata to a new record', function () {
    InstanceStore::create(7, 'new-instance', 'ticket', ['step' => 1], 3);

    $record = InstanceStore::read(7, 'new-instance');

    expect($record)->toMatchArray([
        'alias' => 'ticket',
        'state' => ['step' => 1],
        'rev' => 3,
        'created_at' => 1788220800,
        'renewed_at' => 1788220800,
        'expires_at' => 1788222600,
        'absolute_expires_at' => 1788249600,
    ]);
});

it('preserves expiry when renewed before the minimum interval', function () {
    InstanceStore::create(7, 'early-renewal', 'ticket', ['step' => 1], 0);
    Carbon::setTestNow('2026-09-01 00:01:29 UTC');

    $updated = InstanceStore::update(7, 'early-renewal', 'ticket', ['step' => 2], 1);
    $record = InstanceStore::read(7, 'early-renewal');

    expect($updated)->toBeTrue()
        ->and($record['state'])->toBe(['step' => 2])
        ->and($record['rev'])->toBe(1)
        ->and($record['renewed_at'])->toBe(1788220800)
        ->and($record['expires_at'])->toBe(1788222600);
});

it('resets idle expiry at the minimum renewal interval', function () {
    InstanceStore::create(7, 'due-renewal', 'ticket', [], 0);
    Carbon::setTestNow('2026-09-01 00:01:30 UTC');

    InstanceStore::update(7, 'due-renewal', 'ticket', [], 1);
    $record = InstanceStore::read(7, 'due-renewal');

    expect($record['renewed_at'])->toBe(1788220890)
        ->and($record['expires_at'])->toBe(1788222690);
});

it('never renews past the absolute lifetime', function () {
    Cache::store()->put('linker:7:capped-renewal', [
        'alias' => 'ticket',
        'state' => [],
        'rev' => 4,
        'created_at' => 1788220800,
        'renewed_at' => 1788248400,
        'expires_at' => 1788249540,
        'absolute_expires_at' => 1788249600,
    ], now()->addDay());
    Carbon::setTestNow('2026-09-01 07:50:00 UTC');

    $updated = InstanceStore::update(7, 'capped-renewal', 'ticket', [], 5);
    $record = InstanceStore::read(7, 'capped-renewal');

    expect($updated)->toBeTrue()
        ->and($record['renewed_at'])->toBe(1788249000)
        ->and($record['expires_at'])->toBe(1788249600)
        ->and($record['absolute_expires_at'])->toBe(1788249600);

    Carbon::setTestNow('2026-09-01 08:00:00 UTC');

    expect(Cache::store()->get('linker:7:capped-renewal'))->toBeNull();
});

it('renews an authorized validation failure without changing revision or state', function () {
    $user = User::factory()->create(['email' => 'allowed@example.test']);
    InstanceStore::create($user->id, '10d0e49e-5b8f-4ca0-8a0b-7d5fe2f53973', 'lifetimeValidationProbe', ['draft' => 'kept'], 6);
    Carbon::setTestNow('2026-09-01 00:01:30 UTC');

    $response = $this->actingAs($user)->postJson(route('linker.call'), [
        'component' => 'lifetimeValidationProbe',
        'instance' => '10d0e49e-5b8f-4ca0-8a0b-7d5fe2f53973',
        'method' => 'submit',
        'rev' => 6,
        'args' => [],
    ]);
    $record = InstanceStore::read($user->id, '10d0e49e-5b8f-4ca0-8a0b-7d5fe2f53973');

    $response->assertOk()
        ->assertJsonPath('ok', false)
        ->assertJsonPath('kind', LinkerResponse::KIND_VALIDATION)
        ->assertJsonPath('rev', 6);
    expect($record['state'])->toBe(['draft' => 'kept'])
        ->and($record['rev'])->toBe(6)
        ->and($record['renewed_at'])->toBe(1788220890)
        ->and($record['expires_at'])->toBe(1788222690);
});

it('does not renew when authorization fails before validation', function () {
    $user = User::factory()->create(['email' => 'denied@example.test']);
    InstanceStore::create($user->id, '12765e34-2898-4ff0-a8c9-6b6e33ca2c59', 'lifetimeValidationProbe', ['draft' => 'kept'], 6);
    Carbon::setTestNow('2026-09-01 00:01:30 UTC');

    $response = $this->actingAs($user)->postJson(route('linker.call'), [
        'component' => 'lifetimeValidationProbe',
        'instance' => '12765e34-2898-4ff0-a8c9-6b6e33ca2c59',
        'method' => 'submit',
        'rev' => 6,
        'args' => [],
    ]);
    $record = InstanceStore::read($user->id, '12765e34-2898-4ff0-a8c9-6b6e33ca2c59');

    $response->assertOk()
        ->assertJsonPath('kind', LinkerResponse::KIND_POLICY)
        ->assertJsonPath('rev', 6);
    expect($record['state'])->toBe(['draft' => 'kept'])
        ->and($record['rev'])->toBe(6)
        ->and($record['renewed_at'])->toBe(1788220800)
        ->and($record['expires_at'])->toBe(1788222600);
});

it('maps a record disappearing before validation renewal to expired', function () {
    $user = User::factory()->create(['email' => 'allowed@example.test']);
    $instance = '5dfa653b-383c-4e92-83b7-bbacc97313d4';
    InstanceStore::create($user->id, $instance, 'lifetimeValidationProbe', ['draft' => 'kept'], 6);
    LifetimeValidationProbeLinker::$duringValidation = fn () => InstanceStore::forget($user->id, $instance);

    $response = $this->actingAs($user)->postJson(route('linker.call'), [
        'component' => 'lifetimeValidationProbe',
        'instance' => $instance,
        'method' => 'submit',
        'rev' => 6,
        'args' => ['value' => 'invalidated'],
    ]);

    $response->assertConflict()
        ->assertJsonPath('kind', LinkerResponse::KIND_EXPIRED)
        ->assertJsonPath('rev', 0);
    expect(InstanceStore::read($user->id, $instance))->toBeNull();
});

it('rejects an update when its record disappeared after read', function () {
    InstanceStore::create(7, 'missing-update', 'ticket', ['step' => 1], 3);
    InstanceStore::forget(7, 'missing-update');

    $updated = InstanceStore::update(7, 'missing-update', 'ticket', ['step' => 2], 4);

    expect($updated)->toBeFalse()
        ->and(InstanceStore::read(7, 'missing-update'))->toBeNull();
});

it('maps a record disappearing during dispatch to expired without resetting its lifetime', function () {
    $user = User::factory()->create(['email' => 'allowed@example.test']);
    $instance = '1feb4ee8-ee86-48b8-a6cb-6c0356f97b0e';
    InstanceStore::create($user->id, $instance, 'lifetimeValidationProbe', ['draft' => 'kept'], 6);
    LifetimeValidationProbeLinker::$duringSubmit = fn () => InstanceStore::forget($user->id, $instance);

    $response = $this->actingAs($user)->postJson(route('linker.call'), [
        'component' => 'lifetimeValidationProbe',
        'instance' => $instance,
        'method' => 'submit',
        'rev' => 6,
        'args' => ['value' => 'valid'],
    ]);

    $response->assertConflict()
        ->assertJsonPath('kind', LinkerResponse::KIND_EXPIRED)
        ->assertJsonPath('rev', 0);
    expect(InstanceStore::read($user->id, $instance))->toBeNull();
});

it('maps expiry at update time to expired without resetting the absolute cap', function () {
    $user = User::factory()->create(['email' => 'allowed@example.test']);
    $instance = '41207b55-ee09-4694-be8d-e20626266985';
    InstanceStore::create($user->id, $instance, 'lifetimeValidationProbe', ['draft' => 'kept'], 6);
    $record = InstanceStore::read($user->id, $instance);
    LifetimeValidationProbeLinker::$duringSubmit = function () use ($user, $instance, $record): void {
        Cache::store()->put("linker:{$user->id}:{$instance}", [
            ...$record,
            'expires_at' => now()->timestamp,
        ], now()->addDay());
    };

    $response = $this->actingAs($user)->postJson(route('linker.call'), [
        'component' => 'lifetimeValidationProbe',
        'instance' => $instance,
        'method' => 'submit',
        'rev' => 6,
        'args' => ['value' => 'valid'],
    ]);

    $response->assertConflict()
        ->assertJsonPath('kind', LinkerResponse::KIND_EXPIRED)
        ->assertJsonPath('rev', 0);
    expect(InstanceStore::read($user->id, $instance))->toBeNull();
});

it('adds lifecycle metadata to a legacy record without discarding it', function () {
    Cache::store()->put('linker:7:legacy-instance', [
        'alias' => 'ticket',
        'state' => ['step' => 2],
        'rev' => 9,
    ], now()->addDay());

    $record = InstanceStore::read(7, 'legacy-instance');

    expect($record)->toMatchArray([
        'alias' => 'ticket',
        'state' => ['step' => 2],
        'rev' => 9,
        'created_at' => 1788220800,
        'renewed_at' => 1788220800,
        'expires_at' => 1788222600,
        'absolute_expires_at' => 1788249600,
    ])->and(Cache::store()->get('linker:7:legacy-instance'))->toBe($record);
});

it('rejects expired metadata before the cache backend evicts it', function () {
    Cache::store()->put('linker:7:expired-instance', [
        'alias' => 'ticket',
        'state' => ['step' => 2],
        'rev' => 9,
        'created_at' => 1788217200,
        'renewed_at' => 1788219000,
        'expires_at' => 1788220799,
        'absolute_expires_at' => 1788246000,
    ], now()->addDay());

    $record = InstanceStore::read(7, 'expired-instance');

    expect($record)->toBeNull()
        ->and(Cache::store()->has('linker:7:expired-instance'))->toBeFalse();
});

it('rejects metadata exactly at idle expiry before backend eviction', function () {
    Cache::store()->put('linker:7:expiry-boundary', [
        'alias' => 'ticket',
        'state' => [],
        'rev' => 2,
        'created_at' => 1788219000,
        'renewed_at' => 1788219000,
        'expires_at' => 1788220800,
        'absolute_expires_at' => 1788246000,
    ], now()->addDay());

    expect(InstanceStore::read(7, 'expiry-boundary'))->toBeNull()
        ->and(Cache::store()->has('linker:7:expiry-boundary'))->toBeFalse();
});

it('honors lifecycle boundaries using the :store cache store', function (string $store, int $userId) {
    if ($store === 'linker' && ! linkerRedisIntegrationTestsEnabled()) {
        $this->markTestSkipped('Redis integration disabled; set LINKER_REDIS_INTEGRATION_TESTS=true to run it explicitly.');
    }

    config(['linker.store' => $store]);
    $repository = Cache::store($store);
    $availabilityKey = "linker-contract:availability:{$store}:".getmypid();

    if ($store === 'linker') {
        try {
            $repository->put($availabilityKey, 'available', 10);

            if ($repository->pull($availabilityKey) !== 'available') {
                throw new RuntimeException('Redis linker store failed its write/read probe.');
            }
        } catch (RedisException $exception) {
            if (! linkerRedisConnectionUnavailable($exception)) {
                throw $exception;
            }

            $this->markTestSkipped('Redis linker store unavailable: '.$exception->getMessage());
        }
    }

    $instance = "contract-{$store}-lifecycle-".getmypid();

    try {
        $created = InstanceStore::create($userId, $instance, 'ticket', ['step' => 1], 3);
        $original = InstanceStore::read($userId, $instance);
        $duplicate = InstanceStore::create($userId, $instance, 'ticket', ['step' => 99], 99);
        Carbon::setTestNow('2026-09-01 00:01:30 UTC');
        $updated = InstanceStore::update($userId, $instance, 'ticket', ['step' => 2], 4);
        $renewed = InstanceStore::read($userId, $instance);

        expect($created)->toBeTrue()
            ->and($duplicate)->toBeFalse()
            ->and($original['created_at'])->toBe(1788220800)
            ->and($original['absolute_expires_at'])->toBe(1788249600)
            ->and($updated)->toBeTrue()
            ->and($renewed['state'])->toBe(['step' => 2])
            ->and($renewed['rev'])->toBe(4)
            ->and($renewed['created_at'])->toBe($original['created_at'])
            ->and($renewed['absolute_expires_at'])->toBe($original['absolute_expires_at'])
            ->and($renewed['expires_at'])->toBe(1788222690);

        Carbon::setTestNow('2026-09-01 00:31:30 UTC');

        expect(InstanceStore::read($userId, $instance))->toBeNull()
            ->and(InstanceStore::update($userId, $instance, 'ticket', [], 5))->toBeFalse()
            ->and($repository->has("linker:{$userId}:{$instance}"))->toBeFalse();
    } finally {
        InstanceStore::forget($userId, $instance);
        $repository->forget($availabilityKey);
    }
})->with([
    'file' => ['file', 990001],
    'redis' => ['linker', 990002],
]);

it('does not classify contract or configuration failures as Redis availability skips', function () {
    expect(linkerRedisConnectionUnavailable(new RuntimeException('readback mismatch')))->toBeFalse()
        ->and(linkerRedisConnectionUnavailable(new InvalidArgumentException('store is not defined')))->toBeFalse()
        ->and(linkerRedisConnectionUnavailable(new RedisException('unexpected serialization failure')))->toBeFalse()
        ->and(linkerRedisConnectionUnavailable(new RedisException('NOAUTH Authentication required.')))->toBeFalse()
        ->and(linkerRedisConnectionUnavailable(new RedisException('WRONGPASS invalid username-password pair')))->toBeFalse()
        ->and(linkerRedisConnectionUnavailable(new RedisException('Connection refused')))->toBeTrue();
});
