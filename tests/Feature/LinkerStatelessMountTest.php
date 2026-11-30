<?php

use App\Http\LinkerComponents\LinkerComponent;
use App\Models\User;
use App\Support\Linker\LinkerAttributes;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\LinkerRegistry;
use App\Support\Linker\StatelessLinkerToken;
use App\Support\SiteEndpoints;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class StatelessMountProbeLinker extends LinkerComponent
{
    public static string $alias = 'statelessMountProbe';

    public static int $mounts = 0;

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }

    public function mount(array $params = []): void
    {
        self::$mounts++;
    }
}

final class StatefulMountProbeLinker extends LinkerComponent
{
    public static string $alias = 'statefulMountProbe';
}

/** @return array<string, string> */
function linkerMountAttributes(string $attributes): array
{
    preg_match_all('/(data-linker(?:-[a-z]+)*)="([^"]*)"/', $attributes, $matches, PREG_SET_ORDER);

    return collect($matches)
        ->mapWithKeys(fn (array $match): array => [$match[1] => html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5)])
        ->all();
}

/** @return array<string, string> */
function linkerSignedQuery(string $url): array
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query;
}

function linkerMountUser(int $id = 7): User
{
    return User::factory()->make(['id' => $id]);
}

beforeEach(function () {
    LinkerRegistry::flush();
    StatelessMountProbeLinker::$mounts = 0;

    config([
        'app.url' => 'http://localhost',
        'linker.store' => 'array',
        'linker.stateless.idle_minutes' => 30,
        'linker.stateless.max_lifetime_minutes' => 480,
    ]);
});

afterEach(function () {
    LinkerRegistry::flush();
    Str::createUuidsNormally();
});

it('emits alias mode and a valid signed URL for stateless components', function () {
    $this->actingAs(linkerMountUser());
    LinkerRegistry::register('statelessMountProbe', StatelessMountProbeLinker::class);

    $attributes = linkerMountAttributes((string) LinkerAttributes::mount('statelessMountProbe'));
    $request = Request::create($attributes['data-linker-url'], 'POST');

    expect($attributes)
        ->toHaveKey('data-linker', 'statelessMountProbe')
        ->toHaveKey('data-linker-mode', 'stateless')
        ->toHaveKey('data-linker-url')
        ->and(URL::hasValidSignature($request))->toBeTrue();
});

it('does not emit an instance UUID or revision for stateless components', function () {
    $this->actingAs(linkerMountUser());
    LinkerRegistry::register('statelessMountProbe', StatelessMountProbeLinker::class);

    $attributes = linkerMountAttributes((string) LinkerAttributes::mount('statelessMountProbe'));

    expect($attributes)
        ->not->toHaveKeys(['data-linker-instance', 'data-linker-rev']);
});

it('mounts without resolving the configured InstanceStore cache', function () {
    $this->actingAs(linkerMountUser());
    config(['linker.store' => 'missing-linker-test-store']);
    LinkerRegistry::register('statelessMountProbe', StatelessMountProbeLinker::class);

    $attributes = linkerMountAttributes((string) LinkerAttributes::mount('statelessMountProbe'));

    expect(StatelessMountProbeLinker::$mounts)->toBe(0)
        ->and($attributes)->toHaveKey('data-linker-url');
});

it('rejects non-empty stateless mount parameters instead of silently dropping scope', function () {
    $this->actingAs(linkerMountUser());
    LinkerRegistry::register('statelessMountProbe', StatelessMountProbeLinker::class);

    expect(fn () => LinkerAttributes::mount('statelessMountProbe', ['tenant_id' => 12]))
        ->toThrow(InvalidArgumentException::class, 'Stateless 模式不支援掛載參數');
});

it('binds alias user standard expiry and absolute expiry into the signature', function () {
    $this->travelTo('2026-09-02 00:00:00 UTC');
    $user = linkerMountUser();
    $this->actingAs($user);
    LinkerRegistry::register('statelessMountProbe', StatelessMountProbeLinker::class);

    $attributes = linkerMountAttributes((string) LinkerAttributes::mount('statelessMountProbe'));
    $url = $attributes['data-linker-url'];
    $query = linkerSignedQuery($url);

    expect(parse_url($url, PHP_URL_PATH))->toBe('/'.SiteEndpoints::prefix().'/linker/stateless/statelessMountProbe/call')
        ->and($query)->toMatchArray([
            'user' => (string) $user->id,
            'expires' => '1788309000',
            'absolute_expires_at' => '1788336000',
        ])
        ->and($query)->toHaveKey('signature');

    $modifiedAlias = Request::create(str_replace('statelessMountProbe', 'otherAlias', $url), 'POST');
    $modifiedUser = Request::create(str_replace('user=7', 'user=8', $url), 'POST');
    $modifiedAbsoluteExpiry = Request::create(str_replace('1788336000', '1788336001', $url), 'POST');

    expect(URL::hasValidSignature($modifiedAlias))->toBeFalse()
        ->and(URL::hasValidSignature($modifiedUser))->toBeFalse()
        ->and(URL::hasValidSignature($modifiedAbsoluteExpiry))->toBeFalse();
});

it('keeps stateful mount attributes compatible', function () {
    $this->actingAs(linkerMountUser());
    $uuid = Uuid::fromString('22222222-2222-4222-8222-222222222222');
    Str::createUuidsUsing(fn () => $uuid);
    LinkerRegistry::register('statefulMountProbe', StatefulMountProbeLinker::class);

    $attributes = linkerMountAttributes((string) LinkerAttributes::mount('statefulMountProbe'));

    expect($attributes)->toBe([
        'data-linker' => 'statefulMountProbe',
        'data-linker-instance' => (string) $uuid,
        'data-linker-rev' => '0',
        'data-linker-min-delay' => '800',
    ]);
});

it('renews idle expiry without exceeding the immutable absolute expiry', function () {
    $this->travelTo('2026-09-02 00:00:00 UTC');
    $issued = StatelessLinkerToken::issue('statelessMountProbe', 7);
    $absoluteExpiry = (int) linkerSignedQuery($issued)['absolute_expires_at'];

    $this->travelTo('2026-09-02 07:50:00 UTC');
    $renewed = StatelessLinkerToken::renew('statelessMountProbe', 7, $absoluteExpiry);

    expect($renewed)->not->toBeNull()
        ->and(linkerSignedQuery($renewed))->toMatchArray([
            'user' => '7',
            'expires' => '1788336000',
            'absolute_expires_at' => '1788336000',
        ]);
});

it('does not renew at the exact absolute expiry boundary', function () {
    $this->travelTo('2026-09-02 00:00:00 UTC');
    $issued = StatelessLinkerToken::issue('statelessMountProbe', 7);
    $absoluteExpiry = (int) linkerSignedQuery($issued)['absolute_expires_at'];

    $this->travelTo('2026-09-02 08:00:00 UTC');

    expect(StatelessLinkerToken::renew('statelessMountProbe', 7, $absoluteExpiry))->toBeNull();
});

it('emits the configured minimum interaction delay in milliseconds', function () {
    $this->actingAs(linkerMountUser());
    LinkerRegistry::register('statelessMountProbe', StatelessMountProbeLinker::class);

    expect(linkerMountAttributes((string) LinkerAttributes::mount('statelessMountProbe')))
        ->toHaveKey('data-linker-min-delay', '800');

    config(['linker.interaction.min_delay_seconds' => 1.5]);
    expect(linkerMountAttributes((string) LinkerAttributes::mount('statelessMountProbe')))
        ->toHaveKey('data-linker-min-delay', '1500');

    config(['linker.interaction.min_delay_seconds' => -1]);
    expect(linkerMountAttributes((string) LinkerAttributes::mount('statelessMountProbe')))
        ->toHaveKey('data-linker-min-delay', '0');
});
