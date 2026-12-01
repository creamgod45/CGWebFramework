<?php

use App\Support\ComponentPackage\ComponentPackageBuilder;
use Illuminate\Filesystem\Filesystem;

it('builds a deterministic namespace-isolated Composer and npm package', function () {
    $relativeOutput = 'storage/framework/testing/cg-component-package';
    $output = base_path($relativeOutput);
    $files = app(Filesystem::class);
    $files->deleteDirectory($output);

    try {
        $builder = app(ComponentPackageBuilder::class);
        $first = $builder->build($relativeOutput, '1.2.3');
        $second = $builder->build($relativeOutput, '1.2.3', force: true);

        $composer = json_decode($files->get($output.'/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $npm = json_decode($files->get($output.'/package.json'), true, 512, JSON_THROW_ON_ERROR);
        $manifest = json_decode($files->get($output.'/package-manifest.json'), true, 512, JSON_THROW_ON_ERROR);

        expect($first['checksum'])->toBe($second['checksum'])
            ->and($first['files'])->toBeGreaterThan(200)
            ->and($composer['name'])->toBe('cg/component-framework')
            ->and($composer)->not->toHaveKey('version')
            ->and($composer['autoload']['psr-4']['Cg\\ComponentFramework\\'])->toBe('src/')
            ->and($composer['extra']['laravel']['providers'])
            ->toContain('Cg\\ComponentFramework\\ComponentServiceProvider')
            ->and($npm['name'])->toBe('@cg/component-framework')
            ->and($npm['version'])->toBe('1.2.3')
            ->and($manifest['version'])->toBe('1.2.3')
            ->and($manifest['checksum'])->toBe($first['checksum'])
            ->and($files->get($output.'/UPGRADE.md'))->toContain('Cg\\ComponentFramework\\Component\\Card\\Card')
            ->and($files->get($output.'/CHANGELOG.md'))->toContain('## 1.2.3')
            ->and($files->exists($output.'/resources/css/components.css'))->toBeTrue()
            ->and($files->exists($output.'/resources/js/components.js'))->toBeTrue()
            ->and($files->exists($output.'/resources/views/component/Card/CardView.blade.php'))->toBeTrue()
            // 入口引用到的每支模組都要在套件裡（chart/、linker.js 曾經被漏掉）
            ->and($files->exists($output.'/resources/js/chart/index.js'))->toBeTrue()
            ->and($files->exists($output.'/resources/js/linker.js'))->toBeTrue()
            ->and($files->exists($output.'/resources/js/stateBind.js'))->toBeTrue()
            ->and($files->get($output.'/resources/js/components.js'))->toContain('bindState')
            // modal.js 與 notify 的樣式寫在 app.css 元件標記之前，也要一起帶走
            ->and($files->get($output.'/resources/css/components.css'))->toContain('.cg-modal {')
            ->and($files->get($output.'/resources/css/components.css'))->toContain('.cg-note {')
            ->and($files->get($output.'/resources/css/components.css'))->not->toContain('.profile-avatar')
            ->and($npm['peerDependencies'])->toHaveKeys(['chart.js', '@amcharts/amcharts5'])
            ->and($files->exists($output.'/lang/en/linker.php'))->toBeTrue()
            ->and($files->exists($output.'/src/Support/Linker/LinkerHalt.php'))->toBeTrue()
            ->and($files->get($output.'/config/cg-components.php'))->toContain("'chart' =>")
            // renderBlade + Linker 執行環境：端點、指令、設定、樣板與前端入口
            ->and($files->exists($output.'/resources/js/runtime.js'))->toBeTrue()
            ->and($files->exists($output.'/resources/js/renderToken.js'))->toBeTrue()
            ->and($files->exists($output.'/resources/js/notify.js'))->toBeTrue()
            ->and($files->exists($output.'/src/Http/Controllers/LinkerController.php'))->toBeTrue()
            ->and($files->exists($output.'/src/Http/Controllers/RenderBladeController.php'))->toBeTrue()
            ->and($files->exists($output.'/src/Console/Commands/MakeLinkerCommand.php'))->toBeTrue()
            ->and($files->exists($output.'/src/Console/Commands/MakeLinkerActionCommand.php'))->toBeTrue()
            ->and($files->exists($output.'/src/Console/Commands/LinkerListCommand.php'))->toBeTrue()
            ->and($files->exists($output.'/config/linker.php'))->toBeTrue()
            ->and($files->exists($output.'/stubs/linker.component.stub'))->toBeTrue()
            ->and($files->exists($output.'/stubs/linker.action.js.stub'))->toBeTrue()
            ->and($files->get($output.'/routes/web.php'))->toContain("->name('linker.call')")
            ->and($files->get($output.'/src/ComponentServiceProvider.php'))->toContain('MakeLinkerCommand::class')
            // 原專案在標記之後加的動作（ui.test）是應用程式的，不能跟著出去
            ->and($files->get($output.'/resources/js/linker/actions.js'))->not->toContain('make:linker-action')
            ->and($files->get($output.'/resources/js/linker/actions.js'))->not->toContain("register('ui.test'");

        // 套件 provider 內建的 PHP 動作規格與套件 actions.js 的 JS 實作一對一
        preg_match_all("/(?<![\\w.])register\\(\\s*'([^']+)'/", $files->get($output.'/resources/js/linker/actions.js'), $jsActions);
        preg_match('/BUILTIN_ACTIONS = \[(.*?)\n    \];/s', $files->get($output.'/src/ComponentServiceProvider.php'), $block);
        preg_match_all("/^        '([a-z]+\\.[a-zA-Z]+)' =>/m", $block[1] ?? '', $phpActions);
        $jsNames = $jsActions[1];
        $phpNames = $phpActions[1];
        sort($jsNames);
        sort($phpNames);

        expect($phpNames)->not->toBe([])
            ->and($phpNames)->toBe($jsNames);

        // 套件內所有 relative import 都要解析得到檔案
        $unresolved = [];
        foreach ($files->allFiles($output.'/resources/js') as $file) {
            preg_match_all('#\\bfrom\\s*[\'"](\\.[^\'"?]+)#', $files->get($file->getPathname()), $imports);
            foreach ($imports[1] as $import) {
                if (! is_file(dirname($file->getPathname()).'/'.$import)) {
                    $unresolved[] = $file->getRelativePathname().' -> '.$import;
                }
            }
        }

        expect($unresolved)->toBe([]);

        $leaks = [];
        foreach ([$output.'/src', $output.'/resources/views'] as $directory) {
            foreach ($files->allFiles($directory) as $file) {
                if (str_contains($files->get($file->getPathname()), 'App\\')) {
                    $leaks[] = $file->getRelativePathname();
                }
            }
        }

        expect($leaks)->toBe([]);

        $prefix = 'Cg\\ComponentFramework\\';
        $autoload = static function (string $class) use ($prefix, $output): void {
            if (! str_starts_with($class, $prefix)) {
                return;
            }

            $path = $output.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

            if (is_file($path)) {
                require_once $path;
            }
        };

        spl_autoload_register($autoload, prepend: true);
        try {
            $builtinClass = 'Cg\\ComponentFramework\\Component\\Catalog\\BuiltinComponents';
            $badgeClass = 'Cg\\ComponentFramework\\Component\\Badge\\Badge';
            $definitions = $builtinClass::definitions();
            $badge = $badgeClass::make('Ready');

            // 內建 chart 驅動的 manifest 要從套件自己的 resources/ 讀，不是使用者專案的
            $driverNames = [];
            foreach (['AmChartsDriver', 'ChartJsDriver'] as $driver) {
                $driverClass = 'Cg\\ComponentFramework\\Component\\Chart\\Drivers\\'.$driver;
                $instance = new $driverClass;
                $driverNames[] = $instance->name();
                $manifest = (new ReflectionMethod($instance, 'manifestPath'))->invoke($instance);

                expect($manifest)->toStartWith($output.'/resources/js/chart/drivers/')
                    ->and($instance->capabilities())->not->toBe([]);
            }

            expect($driverNames)->toBe(['amcharts', 'chartjs']);

            expect($definitions)->toHaveCount(61)
                ->and($definitions[0]->componentClass())
                ->toStartWith('Cg\\ComponentFramework\\Component\\')
                ->and($badge->nodeType())->toBe('badge');
        } finally {
            spl_autoload_unregister($autoload);
        }
    } finally {
        $files->deleteDirectory($output);
    }
});

it('protects package output and version boundaries', function () {
    $builder = app(ComponentPackageBuilder::class);
    $relativeOutput = 'storage/framework/testing/cg-component-package-boundary';
    $output = base_path($relativeOutput);
    app(Filesystem::class)->deleteDirectory($output);

    try {
        $builder->build($relativeOutput, '0.1.0');

        expect(fn () => $builder->build($relativeOutput, '0.1.0'))
            ->toThrow(InvalidArgumentException::class, '已存在')
            ->and(fn () => $builder->build('/tmp/cg-component-package', '0.1.0'))
            ->toThrow(InvalidArgumentException::class, '必須位於目前專案內')
            ->and(fn () => $builder->build('build/invalid-version', 'latest'))
            ->toThrow(InvalidArgumentException::class, '不是合法 SemVer');
    } finally {
        app(Filesystem::class)->deleteDirectory($output);
    }
});

it('exposes the package builder through a guarded Artisan command', function () {
    $relativeOutput = 'storage/framework/testing/cg-component-package-command';
    $output = base_path($relativeOutput);
    app(Filesystem::class)->deleteDirectory($output);

    try {
        $this->artisan('component:package', [
            'output' => $relativeOutput,
            '--package-version' => '2.0.0-beta.1',
        ])
            ->expectsOutputToContain('package built successfully')
            ->expectsOutputToContain('2.0.0-beta.1')
            ->assertSuccessful();

        $this->artisan('component:package', [
            'output' => $relativeOutput,
            '--package-version' => '2.0.0-beta.1',
        ])->assertFailed();
    } finally {
        app(Filesystem::class)->deleteDirectory($output);
    }
});
