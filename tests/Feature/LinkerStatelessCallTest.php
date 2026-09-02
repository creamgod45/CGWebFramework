<?php

use App\Attributes\Linker\Authorize;
use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Http\Controllers\StatelessLinkerController;
use App\Http\LinkerComponents\LinkerComponent;
use App\Http\Requests\StatelessLinkerRequest;
use App\Models\User;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\LinkerRegistry;
use App\Support\Linker\LinkerResponse;
use App\Support\Linker\StatelessLinkerToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

final class StatelessCallProbeLinker extends LinkerComponent
{
    public static string $alias = 'statelessCallProbe';

    public static int $invocations = 0;

    public static int $writeInvocations = 0;

    public static int $cachedInvocations = 0;

    public static int $boots = 0;

    public static bool $throwDuringBoot = false;

    /** @var resource|null */
    public static mixed $raceSocket = null;

    /** @var list<string> */
    public static array $allowedReferers = [];

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }

    public function allowsRefererUrls(): array
    {
        return self::$allowedReferers;
    }

    public function booted(): void
    {
        self::$boots++;

        if (self::$throwDuringBoot) {
            throw new RuntimeException('stateless boot failed');
        }
    }

    #[Computable]
    public function ping(array $args): LinkerResponse
    {
        self::$invocations++;

        return $this->ok(['pong' => true]);
    }

    #[Computable(cache: true, seconds: 300)]
    public function cached(array $args): LinkerResponse
    {
        self::$cachedInvocations++;

        return $this->ok(['cached' => true]);
    }

    #[Computable]
    #[Authorize('stateless-call.allowed')]
    public function restricted(array $args): LinkerResponse
    {
        self::$invocations++;

        return $this->ok(['authorized' => true]);
    }

    #[Computable]
    #[Validate([
        'name' => ['required', 'string', 'max:32'],
    ])]
    public function validated(array $args): LinkerResponse
    {
        self::$invocations++;

        return $this->ok(['name' => $args['name']]);
    }

    #[Computable]
    public function fatal(array $args): LinkerResponse
    {
        throw new RuntimeException('stateless fixture failed');
    }

    #[Computable]
    #[Validate([
        'request_id' => ['required', 'uuid'],
    ])]
    public function writeOnce(array $args): LinkerResponse
    {
        self::$writeInvocations++;
        $created = DB::transaction(fn (): bool => DB::table('notebook')->insertOrIgnore([
            'user_id' => auth()->id(),
            'name' => $args['request_id'],
            'color' => 'slate',
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1);

        return $this->ok(['created' => $created]);
    }

    #[Computable]
    #[Validate([
        'request_id' => ['required', 'uuid'],
    ])]
    public function raceWriteOnce(array $args): LinkerResponse
    {
        self::$writeInvocations++;

        $created = DB::transaction(function () use ($args): bool {
            if (! is_resource(self::$raceSocket)) {
                throw new RuntimeException('Race barrier socket is not configured.');
            }

            fwrite(self::$raceSocket, "transaction-ready\n");
            readStatelessRaceLine(self::$raceSocket, hrtime(true) + 5_000_000_000);

            return DB::table('notebook')->insertOrIgnore([
                'user_id' => auth()->id(),
                'name' => $args['request_id'],
                'color' => 'slate',
                'created_at' => now(),
                'updated_at' => now(),
            ]) === 1;
        });

        return $this->ok(['created' => $created]);
    }

    #[Computable]
    #[Validate([
        'request_id' => ['required', 'uuid'],
    ])]
    public function writeTwiceThenFail(array $args): LinkerResponse
    {
        return DB::transaction(function () use ($args): never {
            foreach (['first', 'second'] as $suffix) {
                DB::table('notebook')->insert([
                    'user_id' => auth()->id(),
                    'name' => $args['request_id'].':'.$suffix,
                    'color' => 'slate',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            throw new RuntimeException('rollback stateless fixture');
        });
    }

    public function hidden(array $args): LinkerResponse
    {
        return $this->ok();
    }
}

final class StatefulCallProbeLinker extends LinkerComponent
{
    public static string $alias = 'statefulCallProbe';
}

/** @return array<string, mixed> */
function statelessCallPayload(string $method = 'ping', array $args = [], ?string $requestId = null): array
{
    if ($requestId !== null) {
        $args['request_id'] = $requestId;
    }

    return [
        'method' => $method,
        'args' => $args,
    ];
}

/** @return array<string, string> */
function statelessCallQuery(string $url): array
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query;
}

function replaceStatelessQuery(string $url, string $key, string $value): string
{
    $query = statelessCallQuery($url);
    $query[$key] = $value;

    return strtok($url, '?').'?'.http_build_query($query);
}

function enforceStatelessProductionCsrf(): void
{
    $application = app();
    $middleware = new class($application, $application['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    };

    $application->instance(PreventRequestForgery::class, $middleware);
}

/** @param resource $socket */
function readStatelessRaceLine($socket, int $deadlineNanoseconds): string
{
    stream_set_blocking($socket, false);
    $buffer = '';

    while (($newline = strpos($buffer, "\n")) === false) {
        $remaining = $deadlineNanoseconds - hrtime(true);

        if ($remaining <= 0) {
            throw new RuntimeException('Timed out waiting for stateless race worker.');
        }

        $read = [$socket];
        $write = null;
        $except = null;
        $ready = stream_select(
            $read,
            $write,
            $except,
            intdiv($remaining, 1_000_000_000),
            intdiv($remaining % 1_000_000_000, 1_000),
        );

        if ($ready === false) {
            throw new RuntimeException('Unable to wait for stateless race worker socket.');
        }

        if ($ready === 0) {
            continue;
        }

        $chunk = fread($socket, 8192);

        if ($chunk === false || ($chunk === '' && feof($socket))) {
            throw new RuntimeException('Stateless race worker closed socket before replying.');
        }

        $buffer .= $chunk;
    }

    return substr($buffer, 0, $newline);
}

function terminateStatelessRaceWorker(int $processId): void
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

function finishStatelessRaceWorker(int $processId, int $deadlineNanoseconds): int
{
    do {
        $waited = pcntl_waitpid($processId, $status, WNOHANG);

        if ($waited === $processId) {
            return $status;
        }

        if ($waited === -1) {
            throw new RuntimeException("Unable to wait for stateless race worker {$processId}.");
        }

        time_nanosleep(0, 1_000_000);
    } while (hrtime(true) < $deadlineNanoseconds);

    terminateStatelessRaceWorker($processId);

    throw new RuntimeException("Timed out waiting for stateless race worker {$processId} to exit.");
}

/**
 * @param  array<int, resource>  $sockets
 * @param  list<int>  $processIds
 * @param  array<int, true>  $reaped
 */
function cleanUpStatelessRaceWorkers(array $sockets, array $processIds, array $reaped): void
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
            terminateStatelessRaceWorker($processId);
        }
    }
}

function exitStatelessRaceWorkerWithoutInheritedShutdownHandlers(): never
{
    pcntl_exec(PHP_BINARY, ['-n', '-r', 'exit(0);']);

    exit(1);
}

/** @return array<string, mixed> */
function dispatchStatelessRaceRequest(string $url, User $user, string $requestId): array
{
    DB::purge('stateless_race');
    Auth::guard()->setUser($user);

    $request = StatelessLinkerRequest::create(
        $url,
        'POST',
        statelessCallPayload('raceWriteOnce', requestId: $requestId),
        server: ['HTTP_ACCEPT' => 'application/json'],
    );
    $route = app('router')->getRoutes()->match($request);
    $request->setRouteResolver(fn () => $route);
    $request->setUserResolver(fn () => $user);
    $request->setContainer(app());
    $request->setRedirector(app('redirect'));
    app()->instance('request', $request);
    $request->validateResolved();

    $response = (new StatelessLinkerController)($request);

    return json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
}

/** @return list<array{response: array<string, mixed>, invocations: int}> */
function runStatelessDatabaseRace(string $url, User $user, string $requestId): array
{
    $controlSockets = [];
    $processIds = [];
    $reaped = [];

    try {
        for ($worker = 0; $worker < 2; $worker++) {
            $control = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);

            if ($control === false) {
                throw new RuntimeException('Unable to create stateless race control sockets.');
            }

            $processId = pcntl_fork();

            if ($processId === -1) {
                fclose($control[0]);
                fclose($control[1]);

                throw new RuntimeException('Unable to fork stateless race worker.');
            }

            if ($processId === 0) {
                fclose($control[0]);

                foreach ($controlSockets as $inheritedSocket) {
                    fclose($inheritedSocket);
                }

                fwrite($control[1], "ready\n");
                readStatelessRaceLine($control[1], hrtime(true) + 5_000_000_000);

                try {
                    StatelessCallProbeLinker::$raceSocket = $control[1];
                    $response = dispatchStatelessRaceRequest($url, $user, $requestId);
                    fwrite($control[1], json_encode([
                        'response' => $response,
                        'invocations' => StatelessCallProbeLinker::$writeInvocations,
                    ], JSON_THROW_ON_ERROR)."\n");
                } catch (Throwable $exception) {
                    fwrite($control[1], json_encode([
                        'exception' => $exception::class,
                        'message' => $exception->getMessage(),
                    ], JSON_THROW_ON_ERROR)."\n");
                }

                fclose($control[1]);
                exitStatelessRaceWorkerWithoutInheritedShutdownHandlers();
            }

            fclose($control[1]);
            $controlSockets[] = $control[0];
            $processIds[] = $processId;
        }

        $deadline = hrtime(true) + 10_000_000_000;

        foreach ($controlSockets as $socket) {
            if (readStatelessRaceLine($socket, $deadline) !== 'ready') {
                throw new RuntimeException('Stateless race worker sent invalid ready signal.');
            }
        }

        foreach ($controlSockets as $socket) {
            fwrite($socket, "go\n");
        }

        foreach ($controlSockets as $socket) {
            if (readStatelessRaceLine($socket, $deadline) !== 'transaction-ready') {
                throw new RuntimeException('Stateless race worker did not enter transaction barrier.');
            }
        }

        foreach ($controlSockets as $socket) {
            fwrite($socket, "write\n");
        }

        $results = [];

        foreach ($controlSockets as $socket) {
            $payload = json_decode(readStatelessRaceLine($socket, $deadline), true, flags: JSON_THROW_ON_ERROR);

            if (isset($payload['exception'])) {
                throw new RuntimeException($payload['exception'].': '.$payload['message']);
            }

            $results[] = $payload;
        }

        $reapDeadline = hrtime(true) + 10_000_000_000;

        foreach ($processIds as $processId) {
            $status = finishStatelessRaceWorker($processId, $reapDeadline);
            $reaped[$processId] = true;

            if (! pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) {
                throw new RuntimeException("Stateless race worker {$processId} exited abnormally.");
            }
        }

        return $results;
    } finally {
        cleanUpStatelessRaceWorkers($controlSockets, $processIds, $reaped);
    }
}

beforeEach(function () {
    LinkerRegistry::flush();
    LinkerRegistry::register(StatelessCallProbeLinker::$alias, StatelessCallProbeLinker::class);
    LinkerRegistry::register(StatefulCallProbeLinker::$alias, StatefulCallProbeLinker::class);

    StatelessCallProbeLinker::$invocations = 0;
    StatelessCallProbeLinker::$writeInvocations = 0;
    StatelessCallProbeLinker::$cachedInvocations = 0;
    StatelessCallProbeLinker::$boots = 0;
    StatelessCallProbeLinker::$throwDuringBoot = false;
    StatelessCallProbeLinker::$raceSocket = null;
    StatelessCallProbeLinker::$allowedReferers = [];

    config([
        'app.debug' => false,
        'app.url' => 'http://localhost',
        'linker.store' => 'missing-stateless-call-store',
        'linker.stateless.idle_minutes' => 30,
        'linker.stateless.max_lifetime_minutes' => 480,
        'linker.strict.referer' => true,
        'linker.strict.require_referer' => false,
    ]);

    Gate::define('stateless-call.allowed', fn (): bool => true);
});

afterEach(function () {
    LinkerRegistry::flush();
});

it('dispatches a valid signed call without resolving InstanceStore cache', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);

    $response = $this->actingAs($user)->postJson($url, statelessCallPayload());

    $response
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('data.pong', true)
        ->assertJsonPath('url', fn (string $renewedUrl): bool => URL::hasValidSignature(Request::create($renewedUrl)));
    expect(StatelessCallProbeLinker::$invocations)->toBe(1);
    expect(StatelessCallProbeLinker::$boots)->toBe(1);
});

it('returns expired JSON with 409 when signed URL idle lifetime has passed', function () {
    $this->travelTo('2026-09-02 00:00:00 UTC');
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);
    $this->travelTo('2026-09-02 00:30:01 UTC');

    $response = $this->actingAs($user)->postJson($url, statelessCallPayload());

    $response
        ->assertConflict()
        ->assertJsonPath('kind', LinkerResponse::KIND_EXPIRED)
        ->assertJsonMissingPath('url');
    expect(StatelessCallProbeLinker::$invocations)->toBe(0);
    expect(StatelessCallProbeLinker::$boots)->toBe(0);
});

it('returns expired JSON with 409 for every signed capability modification', function (string $modification) {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);

    $modifiedUrl = match ($modification) {
        'alias' => str_replace('/statelessCallProbe/', '/statefulCallProbe/', $url),
        'user' => replaceStatelessQuery($url, 'user', '999999'),
        'expires' => replaceStatelessQuery(
            $url,
            'expires',
            (string) ((int) statelessCallQuery($url)['expires'] + 1),
        ),
        'absolute_expires_at' => replaceStatelessQuery(
            $url,
            'absolute_expires_at',
            (string) ((int) statelessCallQuery($url)['absolute_expires_at'] + 1),
        ),
    };

    $response = $this->actingAs($user)->postJson($modifiedUrl, statelessCallPayload());

    $response
        ->assertConflict()
        ->assertJsonPath('kind', LinkerResponse::KIND_EXPIRED)
        ->assertJsonMissingPath('url');
})->with([
    'alias' => 'alias',
    'user' => 'user',
    'expires' => 'expires',
    'absolute expiry' => 'absolute_expires_at',
]);

it('enforces absolute expiry at exact timestamp even when Laravel signature remains valid', function () {
    $this->travelTo('2026-09-02 00:00:00 UTC');
    $user = User::factory()->create();
    $absoluteExpiry = now()->timestamp;
    $url = URL::temporarySignedRoute(StatelessLinkerToken::ROUTE_NAME, now(), [
        'alias' => StatelessCallProbeLinker::$alias,
        'user' => $user->id,
        'absolute_expires_at' => $absoluteExpiry,
    ]);

    expect(URL::hasValidSignature(Request::create($url, 'POST')))->toBeTrue();

    $this->actingAs($user)
        ->postJson($url, statelessCallPayload())
        ->assertConflict()
        ->assertJsonPath('kind', LinkerResponse::KIND_EXPIRED)
        ->assertJsonMissingPath('url');
});

it('returns policy with 403 when signed capability belongs to another user', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $owner->id);

    $response = $this->actingAs($otherUser)->postJson($url, statelessCallPayload());

    $response
        ->assertForbidden()
        ->assertJsonPath('kind', LinkerResponse::KIND_POLICY)
        ->assertJsonMissingPath('url');
});

it('uses signed route alias and ignores unexpected body aliases', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);

    $response = $this->actingAs($user)->postJson($url, statelessCallPayload() + [
        'alias' => StatefulCallProbeLinker::$alias,
        'component' => StatefulCallProbeLinker::$alias,
    ]);

    $response->assertOk()->assertJsonPath('data.pong', true);
    expect(StatelessCallProbeLinker::$invocations)->toBe(1);
});

it('returns policy with 404 when stateful alias uses stateless endpoint', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatefulCallProbeLinker::$alias, $user->id);

    $this->actingAs($user)
        ->postJson($url, statelessCallPayload())
        ->assertNotFound()
        ->assertJsonPath('kind', LinkerResponse::KIND_POLICY)
        ->assertJsonMissingPath('url');
});

it('rejects malformed bodies after stateful mode confusion with policy instead of validation', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatefulCallProbeLinker::$alias, $user->id);

    $this->actingAs($user)
        ->postJson($url, ['method' => '9 invalid', 'args' => 'not-an-array'])
        ->assertNotFound()
        ->assertJsonPath('kind', LinkerResponse::KIND_POLICY)
        ->assertJsonMissingValidationErrors(['method', 'args']);
});

it('rejects malformed bodies after unknown signed aliases with policy instead of validation', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue('unknownStatelessAlias', $user->id);

    $this->actingAs($user)
        ->postJson($url, ['method' => '9 invalid', 'args' => 'not-an-array'])
        ->assertNotFound()
        ->assertJsonPath('kind', LinkerResponse::KIND_POLICY)
        ->assertJsonMissingValidationErrors(['method', 'args']);
});

it('returns policy with 404 before cache access when stateless alias uses stateful endpoint', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(route('linker.call'), [
            'component' => StatelessCallProbeLinker::$alias,
            'instance' => '11111111-1111-4111-8111-111111111111',
            'method' => 'ping',
            'rev' => 0,
            'args' => [],
        ])
        ->assertNotFound()
        ->assertJsonPath('kind', LinkerResponse::KIND_POLICY);
});

it('returns 419 for guest requests with missing or invalid CSRF', function (?string $token) {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);
    enforceStatelessProductionCsrf();

    $payload = statelessCallPayload();

    if ($token !== null) {
        $payload['_token'] = $token;
    }

    $this->withSession(['_token' => 'valid-csrf-token'])
        ->postJson($url, $payload)
        ->assertStatus(419);
})->with([
    'missing token' => null,
    'invalid token' => 'invalid-csrf-token',
]);

it('reaches auth and returns 401 for guests with valid CSRF', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);
    enforceStatelessProductionCsrf();

    $this->withSession(['_token' => 'valid-csrf-token'])
        ->postJson($url, statelessCallPayload() + ['_token' => 'valid-csrf-token'])
        ->assertUnauthorized();
});

it('enforces CSRF through web middleware when test bypass is removed', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);
    enforceStatelessProductionCsrf();

    $this->actingAs($user)
        ->postJson($url, statelessCallPayload())
        ->assertStatus(419);
    expect(StatelessCallProbeLinker::$invocations)->toBe(0);
    expect(StatelessCallProbeLinker::$boots)->toBe(0);
});

it('applies strict referer checks before method exposure', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);
    StatelessCallProbeLinker::$allowedReferers = ['/allowed'];

    $permitted = $this->actingAs($user)
        ->withHeader('Referer', 'http://localhost/allowed')
        ->postJson($url, statelessCallPayload());
    $refused = $this->actingAs($user)
        ->withHeader('Referer', 'http://evil.test/allowed')
        ->postJson($url, statelessCallPayload('doesNotExist'));

    $permitted->assertOk()->assertJsonPath('data.pong', true);
    $refused
        ->assertOk()
        ->assertJsonPath('kind', LinkerResponse::KIND_POLICY)
        ->assertJsonPath('message', __('linker.referer'))
        ->assertJsonMissingPath('url');
    expect(StatelessCallProbeLinker::$boots)->toBe(1);
});

it('returns policy without renewal for methods missing Computable', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);

    $this->actingAs($user)
        ->postJson($url, statelessCallPayload('hidden'))
        ->assertOk()
        ->assertJsonPath('kind', LinkerResponse::KIND_POLICY)
        ->assertJsonMissingPath('url');
    expect(StatelessCallProbeLinker::$boots)->toBe(0);
});

it('returns policy without renewal when Authorize denies call', function () {
    Gate::define('stateless-call.allowed', fn (): bool => false);
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);

    $this->actingAs($user)
        ->postJson($url, statelessCallPayload('restricted'))
        ->assertOk()
        ->assertJsonPath('kind', LinkerResponse::KIND_POLICY)
        ->assertJsonMissingPath('url');
    expect(StatelessCallProbeLinker::$invocations)->toBe(0)
        ->and(StatelessCallProbeLinker::$boots)->toBe(0);
});

it('renews signed URL for authorized validation responses', function () {
    $this->travelTo('2026-09-02 00:00:00 UTC');
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);
    $originalQuery = statelessCallQuery($url);
    $this->travelTo('2026-09-02 00:10:00 UTC');

    $response = $this->actingAs($user)->postJson($url, statelessCallPayload('validated'));

    $response
        ->assertOk()
        ->assertJsonPath('kind', LinkerResponse::KIND_VALIDATION)
        ->assertJsonPath('errors.name.0', 'The name field is required.')
        ->assertJsonPath('url', function (string $renewedUrl) use ($originalQuery): bool {
            $renewedQuery = statelessCallQuery($renewedUrl);

            return $renewedQuery['absolute_expires_at'] === $originalQuery['absolute_expires_at']
                && $renewedQuery['expires'] === '1788309600';
        });
    expect(StatelessCallProbeLinker::$boots)->toBe(0);
});

it('returns fatal without renewal when stateless boot fails after all dispatch checks', function () {
    StatelessCallProbeLinker::$throwDuringBoot = true;
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);

    $response = $this->actingAs($user)->postJson($url, statelessCallPayload());

    $response
        ->assertOk()
        ->assertJsonPath('kind', LinkerResponse::KIND_FATAL)
        ->assertJsonMissingPath('url');
    expect(StatelessCallProbeLinker::$boots)->toBe(1)
        ->and(StatelessCallProbeLinker::$invocations)->toBe(0);
});

it('boots every accepted cached call while invoking cached method once', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);

    $first = $this->actingAs($user)->postJson($url, statelessCallPayload('cached'));
    $second = $this->actingAs($user)->postJson($url, statelessCallPayload('cached'));

    $first
        ->assertOk()
        ->assertJsonPath('data.cached', true)
        ->assertJsonPath('url', fn (string $renewedUrl): bool => URL::hasValidSignature(Request::create($renewedUrl)));
    $second
        ->assertOk()
        ->assertJsonPath('data.cached', true)
        ->assertJsonPath('url', fn (string $renewedUrl): bool => URL::hasValidSignature(Request::create($renewedUrl)));
    expect(StatelessCallProbeLinker::$boots)->toBe(2)
        ->and(StatelessCallProbeLinker::$cachedInvocations)->toBe(1);
});

it('does not renew URL for unknown fatal or invalid token responses', function (
    string $method,
    bool $invalidateToken,
    string $expectedKind,
    int $expectedStatus,
) {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);

    if ($invalidateToken) {
        $url = replaceStatelessQuery($url, 'user', '999999');
    }

    $response = $this->actingAs($user)->postJson($url, statelessCallPayload($method));

    $response
        ->assertStatus($expectedStatus)
        ->assertJsonPath('kind', $expectedKind)
        ->assertJsonMissingPath('url')
        ->assertDontSee(StatelessCallProbeLinker::class);
})->with([
    'unknown method' => ['doesNotExist', false, LinkerResponse::KIND_POLICY, 200],
    'fatal method' => ['fatal', false, LinkerResponse::KIND_FATAL, 200],
    'invalid token' => ['ping', true, LinkerResponse::KIND_EXPIRED, 409],
]);

it('returns 422 when transport payload is invalid', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);

    $this->actingAs($user)
        ->postJson($url, ['method' => '9 invalid', 'args' => 'not-an-array'])
        ->assertUnprocessable()
        ->assertJsonPath('ok', false)
        ->assertJsonPath('kind', LinkerResponse::KIND_VALIDATION)
        ->assertJsonPath('errors.method.0', 'The method field format is invalid.')
        ->assertJsonPath('errors.args.0', 'The args field must be an array.')
        ->assertJsonStructure(['data', 'pipeline', 'message'])
        ->assertJsonMissingPath('url');
});

it('returns business validation for malformed request IDs inside args', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);

    $this->actingAs($user)
        ->postJson($url, statelessCallPayload('writeOnce', requestId: 'not-a-uuid'))
        ->assertOk()
        ->assertJsonPath('ok', false)
        ->assertJsonPath('kind', LinkerResponse::KIND_VALIDATION)
        ->assertJsonPath('errors.request_id.0', 'The request id field must be a valid UUID.')
        ->assertJsonPath('url', fn (mixed $url): bool => is_string($url) && $url !== '');
});

it('limits stateless calls to 120 authenticated requests per minute', function () {
    $user = User::factory()->create();
    RateLimiter::clear(sha1((string) $user->id));
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);

    foreach (range(1, 120) as $attempt) {
        $this->actingAs($user)->postJson($url, statelessCallPayload())->assertOk();
    }

    $this->actingAs($user)
        ->postJson($url, statelessCallPayload())
        ->assertTooManyRequests()
        ->assertJsonMissingPath('url');
    RateLimiter::clear(sha1((string) $user->id));
});

it('performs transaction-backed database writes and deduplicates business request IDs', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);
    $requestId = '11111111-1111-4111-8111-111111111111';

    $first = $this->actingAs($user)->postJson($url, statelessCallPayload('writeOnce', requestId: $requestId));
    $second = $this->actingAs($user)->postJson($url, statelessCallPayload('writeOnce', requestId: $requestId));

    $first->assertOk()->assertJsonPath('data.created', true);
    $second->assertOk()->assertJsonPath('data.created', false);
    $this->assertDatabaseHas('notebook', [
        'user_id' => $user->id,
        'name' => $requestId,
    ]);
    expect(DB::table('notebook')->where('user_id', $user->id)->where('name', $requestId)->count())->toBe(1);
});

it('rolls back every database write when a stateless transaction fails', function () {
    $user = User::factory()->create();
    $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);
    $requestId = '22222222-2222-4222-8222-222222222222';

    $response = $this->actingAs($user)
        ->postJson($url, statelessCallPayload('writeTwiceThenFail', requestId: $requestId));

    $response
        ->assertOk()
        ->assertJsonPath('kind', LinkerResponse::KIND_FATAL)
        ->assertJsonMissingPath('url');
    $this->assertDatabaseMissing('notebook', ['name' => $requestId.':first']);
    $this->assertDatabaseMissing('notebook', ['name' => $requestId.':second']);
});

it('creates one business side effect for concurrent calls sharing a signed token and request ID', function () {
    if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
        $this->markTestSkipped('pcntl or posix is unavailable.');
    }

    $databasePath = tempnam(sys_get_temp_dir(), 'linker-stateless-race-');

    if ($databasePath === false) {
        throw new RuntimeException('Unable to create stateless race database.');
    }

    $originalDefaultConnection = config('database.default');
    $sqliteConfiguration = config('database.connections.sqlite');
    $sqliteConfiguration['database'] = $databasePath;
    $sqliteConfiguration['foreign_key_constraints'] = false;
    $sqliteConfiguration['busy_timeout'] = 5000;
    $sqliteConfiguration['journal_mode'] = 'WAL';
    $sqliteConfiguration['transaction_mode'] = 'DEFERRED';

    config([
        'database.default' => 'stateless_race',
        'database.connections.stateless_race' => $sqliteConfiguration,
    ]);

    try {
        DB::purge('stateless_race');
        Schema::connection('stateless_race')->create('notebook', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('name', 64);
            $table->string('color', 16);
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        $user = User::factory()->make(['id' => 7001]);
        $requestId = '33333333-3333-4333-8333-333333333333';
        $url = StatelessLinkerToken::issue(StatelessCallProbeLinker::$alias, $user->id);

        $results = runStatelessDatabaseRace($url, $user, $requestId);
        DB::purge('stateless_race');
        $created = collect($results)->pluck('response.data.created')->sort()->values()->all();
        $invocations = collect($results)->pluck('invocations')->all();

        expect(collect($results)->pluck('response.ok')->all())->toBe([true, true])
            ->and($created)->toBe([false, true])
            ->and($invocations)->toBe([1, 1])
            ->and(DB::table('notebook')
                ->where('user_id', $user->id)
                ->where('name', $requestId)
                ->count())->toBe(1);
    } finally {
        DB::purge('stateless_race');
        config(['database.default' => $originalDefaultConnection]);
        File::delete([$databasePath, $databasePath.'-wal', $databasePath.'-shm']);
    }
});
