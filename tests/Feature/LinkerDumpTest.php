<?php

use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Http\LinkerComponents\LinkerComponent;
use App\Models\User;
use App\Support\Linker\InstanceStore;
use App\Support\Linker\LinkerDumps;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\LinkerRegistry;
use App\Support\Linker\LinkerResponse;
use App\Support\Linker\StatelessLinkerToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\VarDumper\VarDumper;

uses(RefreshDatabase::class);

final class DumpProbeLinker extends LinkerComponent
{
    public static string $alias = 'dumpProbe';

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }

    #[Computable]
    #[Validate(['keyword' => 'nullable|string'])]
    public function chained(array $args): LinkerResponse
    {
        return $this->dump($args, total: 42)->ok(['done' => true]);
    }

    #[Computable]
    public function globalDump(array $args): LinkerResponse
    {
        dump(['from' => 'global']);
        collect([1, 2])->dump();

        return $this->ok(['done' => true]);
    }

    #[Computable]
    public function halt(array $args): LinkerResponse
    {
        $this->dd('stop here');
    }

    #[Computable]
    public function many(array $args): LinkerResponse
    {
        foreach (range(1, LinkerDumps::MAX_DUMPS + 5) as $i) {
            dump($i);
        }

        return $this->ok();
    }
}

final class StatefulDumpProbeLinker extends LinkerComponent
{
    public static string $alias = 'statefulDumpProbe';

    #[Computable]
    public function halt(array $args): LinkerResponse
    {
        $this->set('touched', true);
        $this->dd($this->state());
    }
}

function dumpProbeCall(string $method): array
{
    return ['method' => $method, 'args' => []];
}

beforeEach(function () {
    LinkerRegistry::flush();
    LinkerRegistry::register(DumpProbeLinker::$alias, DumpProbeLinker::class);
    LinkerRegistry::register(StatefulDumpProbeLinker::$alias, StatefulDumpProbeLinker::class);

    config([
        'app.debug' => true,
        'app.url' => 'http://localhost',
        'cache.default' => 'array',
        'linker.store' => null,
        'linker.strict.referer' => false,
    ]);

    $this->user = User::factory()->create();
    $this->url = StatelessLinkerToken::issue(DumpProbeLinker::$alias, $this->user->id);
});

afterEach(function () {
    LinkerRegistry::flush();
});

it('returns $this->dump() output inside the JSON instead of corrupting it', function () {
    $response = $this->actingAs($this->user)
        ->postJson($this->url, ['method' => 'chained', 'args' => ['keyword' => 'abc']]);

    $response->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('data.done', true)
        ->assertJsonCount(2, 'debug.dumps')
        ->assertJsonPath('debug.dumps.0.label', null)
        ->assertJsonPath('debug.dumps.1.label', 'total')
        ->assertJsonPath('debug.dumps.0.source', fn (string $source) => str_starts_with($source, 'tests/Feature/LinkerDumpTest.php:'));

    $debug = $response->json('debug');

    // Laravel 的除錯框：style/script 只在 head 一份，每筆是 <pre class=sf-dump>
    expect($debug['head'])->toContain('Sfdump')
        ->and($debug['dumps'][0]['html'])->toStartWith('<pre class=sf-dump')
        ->and($debug['dumps'][1]['html'])->not->toContain('Sfdump = window.Sfdump')
        ->and($debug['dumps'][0]['text'])->toContain('"keyword" => "abc"')
        ->and($debug['dumps'][1]['text'])->toBe('42');
});

it('captures the global dump() helper and collection dump()', function () {
    $response = $this->actingAs($this->user)->postJson($this->url, dumpProbeCall('globalDump'));

    $response->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonCount(2, 'debug.dumps');

    expect($response->json('debug.dumps.0.text'))->toContain('"from" => "global"')
        ->and($response->json('debug.dumps.0.source'))->toContain('LinkerDumpTest.php');
});

it('turns $this->dd() into a debug failure that keeps the dumps', function () {
    $response = $this->actingAs($this->user)->postJson($this->url, dumpProbeCall('halt'));

    $response->assertOk()
        ->assertJsonPath('ok', false)
        ->assertJsonPath('kind', LinkerResponse::KIND_DEBUG)
        ->assertJsonPath('debug.dumps.0.text', '"stop here"');
});

it('does not persist stateful state or advance rev after dd()', function () {
    $instance = 'a3f0c1de-5d7c-4a8f-9a63-0e8a0d7c1b11';
    Cache::store()->clear();
    InstanceStore::create($this->user->id, $instance, StatefulDumpProbeLinker::$alias, ['touched' => false], 0);

    $response = $this->actingAs($this->user)->postJson(route('linker.call'), [
        'component' => StatefulDumpProbeLinker::$alias,
        'instance' => $instance,
        'method' => 'halt',
        'rev' => 0,
        'args' => [],
    ]);

    $response->assertOk()
        ->assertJsonPath('kind', LinkerResponse::KIND_DEBUG)
        ->assertJsonPath('rev', 0);

    expect($response->json('debug.dumps.0.text'))->toContain('"touched" => true');

    $record = InstanceStore::read($this->user->id, $instance);
    expect($record['rev'])->toBe(0)
        ->and($record['state'])->toBe(['touched' => false]);
});

it('caps the number of dumps per response', function () {
    $response = $this->actingAs($this->user)->postJson($this->url, dumpProbeCall('many'));

    $response->assertOk()
        ->assertJsonCount(LinkerDumps::MAX_DUMPS, 'debug.dumps')
        ->assertJsonPath('debug.dropped', 5);
});

it('swallows dumps in production and only logs a warning', function () {
    config(['app.debug' => false]);
    Log::spy();

    $response = $this->actingAs($this->user)->postJson($this->url, dumpProbeCall('globalDump'));

    $response->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonMissingPath('debug');

    expect($response->getContent())->toStartWith('{');
    Log::shouldHaveReceived('warning')->once();
});

it('leaves no debug field when nothing was dumped', function () {
    $this->actingAs($this->user)
        ->postJson($this->url, dumpProbeCall('nope'))
        ->assertJsonPath('ok', false)
        ->assertJsonMissingPath('debug');
});

it('restores the previous VarDumper handler after the request', function () {
    $seen = [];
    $previous = VarDumper::setHandler(function ($value) use (&$seen) {
        $seen[] = $value;
    });

    try {
        $this->actingAs($this->user)->postJson($this->url, dumpProbeCall('globalDump'))->assertOk();

        expect(LinkerDumps::active())->toBeFalse()
            ->and($seen)->toBe([]);

        VarDumper::dump('after');
        expect($seen)->toBe(['after']);
    } finally {
        VarDumper::setHandler($previous);
    }
});

it('falls back to the normal dump handler outside a Linker request', function () {
    $component = new DumpProbeLinker;
    $seen = [];
    $previous = VarDumper::setHandler(function ($value) use (&$seen) {
        $seen[] = $value;
    });

    try {
        $this->actingAs($this->user);
        $response = $component->dispatch('chained', ['keyword' => 'x'], $this->user->id);

        expect($response->ok)->toBeTrue()
            ->and($seen)->toBe([['keyword' => 'x'], 42]);
    } finally {
        VarDumper::setHandler($previous);
    }
});
