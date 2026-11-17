<?php

use App\Http\LinkerComponents\CustomerLinker;
use App\Http\LinkerComponents\LinkerComponent;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\LinkerRegistry;

final class StatefulModeProbeLinker extends LinkerComponent
{
    public static string $alias = 'statefulModeProbe';
}

abstract class StatelessModeProbeLinker extends LinkerComponent
{
    public static string $alias = 'statelessModeProbe';

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }
}

beforeEach(function () {
    LinkerRegistry::flush();
});

afterEach(function () {
    LinkerRegistry::flush();
});

it('defaults existing components to stateful mode', function () {
    expect(CustomerLinker::mode())->toBe(LinkerMode::Stateful);
});

it('allows components to declare stateless mode', function () {
    expect(StatelessModeProbeLinker::mode())->toBe(LinkerMode::Stateless);
});

it('rejects empty and invalid aliases', function (string $alias) {
    expect(fn () => LinkerRegistry::register($alias, StatefulModeProbeLinker::class))
        ->toThrow(InvalidArgumentException::class, '別名要用 camelCase');
})->with([
    'empty alias' => '',
    'invalid alias' => 'Bad-Alias',
]);

it('resolves a registered mode without instantiating its component', function () {
    // Abstract component cannot be instantiated, but its static mode contract remains valid.
    LinkerRegistry::register('statelessModeProbe', StatelessModeProbeLinker::class);

    expect(LinkerRegistry::mode('statelessModeProbe'))->toBe(LinkerMode::Stateless);
});

it('clears registered mode metadata when flushed', function () {
    LinkerRegistry::register('modeProbe', StatefulModeProbeLinker::class);

    LinkerRegistry::flush();

    expect(LinkerRegistry::mode('modeProbe'))->toBeNull();
});

it('does not allow a registered alias to change mode', function () {
    LinkerRegistry::register('modeProbe', StatefulModeProbeLinker::class);

    expect(fn () => LinkerRegistry::register('modeProbe', StatelessModeProbeLinker::class))
        ->toThrow(InvalidArgumentException::class, 'modeProbe');

    expect(LinkerRegistry::resolve('modeProbe'))->toBe(StatefulModeProbeLinker::class);
    expect(LinkerRegistry::mode('modeProbe'))->toBe(LinkerMode::Stateful);
});
