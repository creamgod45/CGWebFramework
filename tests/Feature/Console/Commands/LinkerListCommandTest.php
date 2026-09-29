<?php

use App\Http\LinkerComponents\LinkerComponent;
use App\Providers\LinkerServiceProvider;
use App\Support\Linker\LinkerAction;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\LinkerRegistry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class LinkerListNoInstantiationProbe extends LinkerComponent
{
    public static string $alias = 'listProbe';

    public static int $refererCalls = 0;

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }

    public function allowsRefererUrls(): array
    {
        self::$refererCalls++;

        return ['probe.*'];
    }
}

beforeEach(function (): void {
    LinkerAction::flush();
    LinkerRegistry::flush();
    LinkerListNoInstantiationProbe::$refererCalls = 0;

    (new LinkerServiceProvider($this->app))->boot();
});

afterEach(function (): void {
    Str::createUuidsNormally();
});

it('lists component modes without instantiating components or resolving cache', function () {
    LinkerRegistry::register(LinkerListNoInstantiationProbe::$alias, LinkerListNoInstantiationProbe::class);
    config([
        'linker.store' => 'must-not-resolve',
        'cache.stores.must-not-resolve' => ['driver' => 'unsupported'],
    ]);
    Cache::shouldReceive('store')->never();

    $this->artisan('linker:list')
        ->expectsOutputToContain('stateless')
        ->assertSuccessful();

    expect(LinkerListNoInstantiationProbe::$refererCalls)->toBe(0);
});

it('checks file cache read write and atomic locks without leaving probe files', function () {
    $cachePath = storage_path('framework/testing/linker-health-'.bin2hex(random_bytes(6)));
    config([
        'linker.store' => 'linker-health-file',
        'cache.stores.linker-health-file' => [
            'driver' => 'file',
            'path' => $cachePath,
            'lock_path' => $cachePath,
        ],
    ]);

    try {
        $this->artisan('linker:list', ['--health' => true])
            ->expectsOutputToContain('store=linker-health-file driver=file')
            ->expectsOutputToContain('Cache read/write')
            ->expectsOutputToContain('Atomic lock')
            ->assertSuccessful();

        expect(File::allFiles($cachePath))->toBe([]);
    } finally {
        File::deleteDirectory($cachePath);
    }
});

it('does not connect to redis unless network cache health is explicitly allowed', function () {
    config([
        'linker.store' => 'linker-health-redis',
        'cache.stores.linker-health-redis' => [
            'driver' => 'redis',
            'connection' => 'connection-that-must-not-be-used',
        ],
    ]);
    Cache::shouldReceive('store')->never();

    $this->artisan('linker:list', ['--health' => true])
        ->expectsOutputToContain('store=linker-health-redis driver=redis')
        ->expectsOutputToContain('--allow-network-cache')
        ->assertFailed();
});

it('rejects invalid linker lifetimes before touching cache', function () {
    config([
        'linker.store' => 'must-not-resolve',
        'cache.stores.must-not-resolve' => ['driver' => 'unsupported'],
        'linker.stateful.idle_minutes' => 10,
        'linker.stateful.renew_interval_seconds' => 600,
        'linker.stateful.max_lifetime_minutes' => 5,
        'linker.stateful.lock_seconds' => 0,
        'linker.stateful.lock_wait_seconds' => 60,
        'linker.stateless.idle_minutes' => 30,
        'linker.stateless.max_lifetime_minutes' => 20,
    ]);
    Cache::shouldReceive('store')->never();

    $this->artisan('linker:list', ['--health' => true])
        ->expectsOutputToContain('Stateful idle <= max lifetime')
        ->expectsOutputToContain('Stateful renew interval < idle window')
        ->expectsOutputToContain('Stateful lock wait < lease')
        ->expectsOutputToContain('Stateless idle <= max lifetime')
        ->assertFailed();
});

it('validates stateless route and signs a token only for an explicit user id', function () {
    LinkerRegistry::register(LinkerListNoInstantiationProbe::$alias, LinkerListNoInstantiationProbe::class);
    config([
        'linker.store' => 'array',
        'cache.default' => 'array',
    ]);

    $this->artisan('linker:list', [
        '--health' => true,
        '--health-user' => '42',
    ])
        ->expectsOutputToContain('Stateless route')
        ->expectsOutputToContain('Stateless signed URL for user #42')
        ->doesntExpectOutputToContain('signature=')
        ->assertSuccessful();
});

it('skips token generation when no stateless component is registered', function () {
    LinkerRegistry::flush();

    config([
        'linker.store' => 'array',
        'cache.default' => 'array',
    ]);

    $this->artisan('linker:list', [
        '--health' => true,
        '--health-user' => '42',
    ])
        ->expectsOutputToContain('Stateless route')
        ->expectsOutputToContain('SKIP（沒有註冊的 Stateless 元件）')
        ->doesntExpectOutputToContain('Stateless signed URL for user #42')
        ->assertSuccessful();
});

it('does not release a contended lock owned by another probe', function () {
    $uuid = Uuid::fromString('33333333-3333-4333-8333-333333333333');
    Str::createUuidsUsing(fn () => $uuid);
    config([
        'linker.store' => 'array',
        'cache.default' => 'array',
    ]);
    $repository = Cache::store('array');
    $heldLock = $repository->lock("linker:health:{$uuid}:lock", 30);

    expect($heldLock->get())->toBeTrue();

    try {
        $this->artisan('linker:list', ['--health' => true])
            ->expectsOutputToContain('lock contention')
            ->assertFailed();

        expect($heldLock->isOwnedByCurrentProcess())->toBeTrue();
        expect($repository->lock("linker:health:{$uuid}:lock", 30)->get())->toBeFalse();
    } finally {
        $heldLock->release();
    }
});

it('requires health mode before allowing network cache checks', function () {
    Cache::shouldReceive('store')->never();

    $this->artisan('linker:list', ['--allow-network-cache' => true])
        ->expectsOutputToContain('--allow-network-cache 與 --health-user 只能搭配 --health')
        ->assertFailed();
});
