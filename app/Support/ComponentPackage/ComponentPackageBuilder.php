<?php

namespace App\Support\ComponentPackage;

use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use RuntimeException;

final class ComponentPackageBuilder
{
    private const PACKAGE_NAMESPACE = 'Cg\\ComponentFramework\\';

    private const CSS_MARKER = '/* --------------------------------------------------------------------------'.PHP_EOL
        .' * CG composable component framework';

    /**
     * Sections of app.css above the component marker that shipped views/JS
     * depend on (modal.js, notify toasts). Each is identified by a line of its
     * banner title and runs until the next banner.
     *
     * @var list<string>
     */
    private const SHARED_CSS_SECTIONS = [
        'notify：toast / callout',
        '彈出視窗：中心彈出',
    ];

    /** @var list<string> */
    private const PHP_DIRECTORIES = [
        'app/Component',
        'app/Schema',
        'app/Page',
        'app/Cluster',
        'app/Attributes/Linker',
    ];

    /** @var array<string, string> */
    private const PHP_FILES = [
        'app/Console/Commands/ComponentListCommand.php' => 'src/Console/Commands/ComponentListCommand.php',
        'app/Console/Commands/LinkerListCommand.php' => 'src/Console/Commands/LinkerListCommand.php',
        'app/Console/Commands/MakeLinkerActionCommand.php' => 'src/Console/Commands/MakeLinkerActionCommand.php',
        'app/Console/Commands/MakeLinkerCommand.php' => 'src/Console/Commands/MakeLinkerCommand.php',
        'app/Enums/NotifyType.php' => 'src/Enums/NotifyType.php',
        'app/Http/Controllers/Controller.php' => 'src/Http/Controllers/Controller.php',
        'app/Http/Controllers/LinkerController.php' => 'src/Http/Controllers/LinkerController.php',
        'app/Http/Controllers/RenderBladeController.php' => 'src/Http/Controllers/RenderBladeController.php',
        'app/Http/Controllers/RenderTokenController.php' => 'src/Http/Controllers/RenderTokenController.php',
        'app/Http/Controllers/StatelessLinkerController.php' => 'src/Http/Controllers/StatelessLinkerController.php',
        'app/Http/LinkerComponents/LinkerComponent.php' => 'src/Http/LinkerComponents/LinkerComponent.php',
        'app/Http/Middleware/CaptureLinkerDumps.php' => 'src/Http/Middleware/CaptureLinkerDumps.php',
        'app/Http/Requests/LinkerRequest.php' => 'src/Http/Requests/LinkerRequest.php',
        'app/Http/Requests/RenderBladeRequest.php' => 'src/Http/Requests/RenderBladeRequest.php',
        'app/Http/Requests/StatelessLinkerRequest.php' => 'src/Http/Requests/StatelessLinkerRequest.php',
        'app/Rules/ValidatorRenderBladeCSRF.php' => 'src/Rules/ValidatorRenderBladeCSRF.php',
        'app/Rules/ViewControllerCallableRule.php' => 'src/Rules/ViewControllerCallableRule.php',
        'app/Support/HtmlMinifier.php' => 'src/Support/HtmlMinifier.php',
        'app/Support/Linker/InstanceStore.php' => 'src/Support/Linker/InstanceStore.php',
        'app/Support/Linker/LinkerAction.php' => 'src/Support/Linker/LinkerAction.php',
        'app/Support/Linker/LinkerAttributes.php' => 'src/Support/Linker/LinkerAttributes.php',
        'app/Support/Linker/LinkerBladeComponentAttributes.php' => 'src/Support/Linker/LinkerBladeComponentAttributes.php',
        'app/Support/Linker/LinkerDispatchResult.php' => 'src/Support/Linker/LinkerDispatchResult.php',
        'app/Support/Linker/LinkerDumps.php' => 'src/Support/Linker/LinkerDumps.php',
        'app/Support/Linker/LinkerHalt.php' => 'src/Support/Linker/LinkerHalt.php',
        'app/Support/Linker/LinkerHtmlDumper.php' => 'src/Support/Linker/LinkerHtmlDumper.php',
        'app/Support/Linker/LinkerMode.php' => 'src/Support/Linker/LinkerMode.php',
        'app/Support/Linker/LinkerRegistry.php' => 'src/Support/Linker/LinkerRegistry.php',
        'app/Support/Linker/LinkerResponse.php' => 'src/Support/Linker/LinkerResponse.php',
        'app/Support/Linker/LinkerScaffold.php' => 'src/Support/Linker/LinkerScaffold.php',
        'app/Support/Linker/RegistrationWriter.php' => 'src/Support/Linker/RegistrationWriter.php',
        'app/Support/Linker/StatelessLinkerToken.php' => 'src/Support/Linker/StatelessLinkerToken.php',
        'app/Support/MenuContext.php' => 'src/Support/MenuContext.php',
        'app/Support/ModalAttributes.php' => 'src/Support/ModalAttributes.php',
        'app/Support/RenderAttributes.php' => 'src/Support/RenderAttributes.php',
        'app/Support/SiteEndpoints.php' => 'src/Support/SiteEndpoints.php',
        'app/Traits/CanRenderCallSafely.php' => 'src/Traits/CanRenderCallSafely.php',
    ];

    /**
     * Generator templates used by make:linker / make:linker-action, shipped
     * verbatim (they carry {{ placeholders }}, not App\ references).
     *
     * @var list<string>
     */
    private const STUBS = ['linker.component.stub', 'linker.action.js.stub'];

    /**
     * Browser entrypoints: components only, and the full runtime (components +
     * renderBlade + Linker). Every relative module they import (statically or
     * via a literal dynamic import) is shipped, so the package can never
     * reference a file that was left behind.
     *
     * @var list<string>
     */
    private const JAVASCRIPT_ENTRIES = ['components.js', 'runtime.js'];

    /**
     * Built-in Linker actions end at this marker in linker/actions.js; what the
     * source application registered after it is application code, not package.
     */
    private const ACTIONS_MARKER = '// make:linker-action';

    /** @var list<string> Language files whose keys the packaged PHP uses. */
    private const LANG_FILES = ['linker.php'];

    /**
     * npm packages the shipped JavaScript imports, with the range the host
     * application must install (written as peerDependencies).
     *
     * @var array<string, string>
     */
    private const NPM_PEERS = [
        '@amcharts/amcharts5' => '^5.21.5',
        '@amcharts/amcharts5-fonts' => '^5.0.1',
        '@amcharts/amcharts5-geodata' => '^5.1.6',
        'chart.js' => '^4.6.1',
        'chartjs-adapter-date-fns' => '^3.0.0',
        'chartjs-plugin-zoom' => '^2.2.0',
        'date-fns' => '^4.4.0',
    ];

    public function __construct(private readonly Filesystem $files) {}

    /** @return array{path: string, version: string, files: int, checksum: string} */
    public function build(string $output, string $version = '0.1.0', bool $force = false): array
    {
        $this->assertVersion($version);
        $output = $this->safeOutputPath($output);

        if ($this->files->exists($output) && ! $force) {
            throw new InvalidArgumentException(
                "Package output 已存在 [{$output}]；確認後使用 --force 取代。"
            );
        }

        $this->files->ensureDirectoryExists(dirname($output));
        $staging = $output.'.tmp-'.bin2hex(random_bytes(6));

        try {
            $this->files->makeDirectory($staging, 0755, true);
            $this->writePhpSources($staging);
            $this->writeViews($staging);
            $this->writeAssets($staging);
            $this->writeLang($staging);
            $this->writePackageFiles($staging, $version);
            $manifest = $this->writeManifest($staging, $version);

            if ($this->files->exists($output)) {
                $this->files->deleteDirectory($output);
            }

            if (! $this->files->moveDirectory($staging, $output)) {
                throw new RuntimeException("無法將 package staging 移到 [{$output}]。 ");
            }

            return [
                'path' => $output,
                'version' => $version,
                'files' => count($manifest['files']),
                'checksum' => $manifest['checksum'],
            ];
        } catch (\Throwable $exception) {
            $this->files->deleteDirectory($staging);

            throw $exception;
        }
    }

    private function writePhpSources(string $staging): void
    {
        foreach (self::PHP_DIRECTORIES as $sourceDirectory) {
            $source = base_path($sourceDirectory);
            $relative = str($sourceDirectory)->after('app/')->toString();

            foreach ($this->files->allFiles($source) as $file) {
                if (! str_ends_with($file->getFilename(), '.php')
                    || str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }

                $target = $staging.'/src/'.$relative.'/'.$file->getRelativePathname();
                $this->writeTransformed($file->getPathname(), $target);
            }
        }

        foreach (self::PHP_FILES as $source => $target) {
            $this->writeTransformed(base_path($source), $staging.'/'.$target);
        }

        $this->writeStub(
            'ComponentServiceProvider.php.stub',
            $staging.'/src/ComponentServiceProvider.php',
            '0.0.0',
        );
    }

    private function writeViews(string $staging): void
    {
        foreach (['Component' => 'component', 'Schema' => 'schema', 'Page' => 'page', 'Cluster' => 'cluster'] as $source => $target) {
            foreach ($this->files->allFiles(app_path($source)) as $file) {
                if (! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }

                $destination = $staging.'/resources/views/'.$target.'/'.$file->getRelativePathname();
                $this->writeTransformed($file->getPathname(), $destination);
            }
        }
    }

    private function writeAssets(string $staging): void
    {
        $root = resource_path('js');

        $modules = [];

        foreach (self::JAVASCRIPT_ENTRIES as $entry) {
            array_push($modules, ...$this->javascriptClosure($root, $entry));
        }

        foreach (array_unique($modules) as $relative) {
            $source = $this->files->get($root.'/'.$relative);

            if ($relative === 'linker/actions.js') {
                $source = $this->builtinActions($source);
            }

            $this->put($staging.'/resources/js/'.$relative, $source);
        }

        $css = $this->files->get(resource_path('css/app.css'));
        $offset = strpos($css, self::CSS_MARKER);

        if ($offset === false) {
            throw new RuntimeException('找不到 Component CSS 邊界 marker。');
        }

        $shared = '';

        foreach (self::SHARED_CSS_SECTIONS as $title) {
            $shared .= $this->cssSection(substr($css, 0, $offset), $title)."\n";
        }

        $componentCss = "@source '../views/**/*.blade.php';\n@source '../js/**/*.js';\n\n"
            .$this->primaryPaletteFallback()."\n"
            .$shared.substr($css, $offset);
        $this->put($staging.'/resources/css/components.css', $componentCss);
    }

    /**
     * linker/actions.js up to the generator marker: the built-in actions. The
     * comment block that introduces the marker and every action registered
     * after it belong to the source application, so they are cut; the host
     * application registers its own actions in resources/js/linker/actions.js.
     */
    private function builtinActions(string $source): string
    {
        $marker = strpos($source, self::ACTIONS_MARKER);
        $export = strpos($source, 'export default');

        if ($marker === false || $export === false || $export < $marker) {
            throw new RuntimeException('linker/actions.js 找不到 make:linker-action 標記或 export default。');
        }

        $comment = strrpos(substr($source, 0, $marker), '/*');
        $cut = $comment === false ? $marker : $comment;

        return rtrim(substr($source, 0, $cut))."\n\n".substr($source, $export);
    }

    /**
     * The shared sections use a `primary` palette that the source application
     * gets from Filament. `@theme default` lets any host palette (Filament or
     * the app's own @theme) win; hosts without one fall back to indigo.
     */
    private function primaryPaletteFallback(): string
    {
        $lines = ['/* `primary` 色票預設對應 indigo；在專案的 @theme 定義 --color-primary-* 即可覆蓋 */', '@theme default {'];

        foreach ([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950] as $shade) {
            $lines[] = "    --color-primary-{$shade}: var(--color-indigo-{$shade});";
        }

        $lines[] = '}';

        return implode("\n", $lines)."\n";
    }

    /**
     * One banner-delimited section of app.css:
     *
     *   /* ----- *\/   <- start
     *   /* title *\/
     *   /* ----- *\/
     *   ...rules...   <- until the next opening banner
     */
    private function cssSection(string $css, string $title): string
    {
        $lines = explode("\n", $css);
        $banners = [];
        $titleLine = null;

        foreach ($lines as $index => $line) {
            if (preg_match('#^/\* -{20,} \*/\s*$#', $line)) {
                $banners[] = $index;
            } elseif ($titleLine === null && str_contains($line, $title)) {
                $titleLine = $index;
            }
        }

        if ($titleLine === null) {
            throw new RuntimeException("找不到 app.css 區段 [{$title}]。");
        }

        $before = array_values(array_filter($banners, fn (int $i) => $i < $titleLine));
        $after = array_values(array_filter($banners, fn (int $i) => $i > $titleLine));

        if ($before === [] || $after === []) {
            throw new RuntimeException("app.css 區段 [{$title}] 缺少上下分隔線。");
        }

        $start = end($before);
        $end = $after[1] ?? count($lines);

        return rtrim(implode("\n", array_slice($lines, $start, $end - $start)))."\n";
    }

    /**
     * Relative module paths (from $root) reachable from $entry, sorted.
     *
     * @return list<string>
     */
    private function javascriptClosure(string $root, string $entry): array
    {
        $seen = [];
        $queue = [$entry];
        $bare = [];

        while ($queue !== []) {
            $relative = array_shift($queue);

            if (isset($seen[$relative])) {
                continue;
            }

            $path = $root.'/'.$relative;

            if (! $this->files->exists($path)) {
                throw new RuntimeException("Package JavaScript source 不存在 [{$path}]。 ");
            }

            $seen[$relative] = true;

            foreach ($this->importSpecifiers($this->files->get($path)) as $specifier) {
                // Vite query suffixes (`./x.js?worker&url`) point at the same file.
                $specifier = explode('?', $specifier, 2)[0];

                if (! str_starts_with($specifier, '.')) {
                    $bare[] = $specifier;

                    continue;
                }

                $queue[] = $this->normalizeRelative(dirname($relative).'/'.$specifier);
            }
        }

        foreach (array_unique($bare) as $specifier) {
            $name = str_starts_with($specifier, '@')
                ? implode('/', array_slice(explode('/', $specifier), 0, 2))
                : explode('/', $specifier)[0];

            if (! array_key_exists($name, self::NPM_PEERS)) {
                throw new RuntimeException("Package JavaScript 引用了未宣告的 npm 套件 [{$name}]，請加入 NPM_PEERS。");
            }
        }

        $files = array_keys($seen);
        sort($files);

        return $files;
    }

    /** @return list<string> */
    private function importSpecifiers(string $source): array
    {
        // Comments may show example imports (`import('./my-driver.js')`): drop them first.
        $source = (string) preg_replace('#/\*.*?\*/#s', '', $source);
        $source = (string) preg_replace('#^\s*//.*$#m', '', $source);

        preg_match_all('#(?:\bfrom\s*|\bimport\s*\(\s*|^\s*import\s+)[\'"]([^\'"]+)[\'"]#m', $source, $matches);

        return array_values(array_unique($matches[1]));
    }

    private function normalizeRelative(string $path): string
    {
        $parts = [];

        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }

            if ($part === '..') {
                if ($parts === []) {
                    throw new RuntimeException("Package JavaScript import 超出 resources/js [{$path}]。");
                }

                array_pop($parts);
            } else {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    private function writeLang(string $staging): void
    {
        foreach ($this->files->directories(lang_path()) as $locale) {
            foreach (self::LANG_FILES as $file) {
                if ($this->files->exists($locale.'/'.$file)) {
                    $this->put($staging.'/lang/'.basename($locale).'/'.$file, $this->files->get($locale.'/'.$file));
                }
            }
        }
    }

    private function writePackageFiles(string $staging, string $version): void
    {
        $this->writeStub('composer.json.stub', $staging.'/composer.json', $version);
        $this->writeStub('package.json.stub', $staging.'/package.json', $version);
        $this->writeStub('README.md.stub', $staging.'/README.md', $version);
        $this->writeStub('CHANGELOG.md.stub', $staging.'/CHANGELOG.md', $version);
        $this->writeStub('UPGRADE.md.stub', $staging.'/UPGRADE.md', $version);
        // The application config is the single source; App\ references in its
        // examples are rewritten like every other shipped file.
        $this->writeTransformed(config_path('cg-components.php'), $staging.'/config/cg-components.php');
        $this->writeTransformed(config_path('linker.php'), $staging.'/config/linker.php');
        $this->writeStub('routes.php.stub', $staging.'/routes/web.php', $version);

        foreach (self::STUBS as $stub) {
            $this->put($staging.'/stubs/'.$stub, $this->files->get(base_path('stubs/'.$stub)));
        }

        $npm = json_decode($this->files->get($staging.'/package.json'), true, 512, JSON_THROW_ON_ERROR);
        $npm['peerDependencies'] = self::NPM_PEERS;
        $this->put(
            $staging.'/package.json',
            (string) json_encode($npm, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL,
        );

        // The provider has no version token, but writing it again here keeps all
        // root package files sourced from the same validated release version.
        $this->writeStub(
            'ComponentServiceProvider.php.stub',
            $staging.'/src/ComponentServiceProvider.php',
            $version,
        );
    }

    /** @return array{schema: int, version: string, files: array<string, string>, checksum: string} */
    private function writeManifest(string $staging, string $version): array
    {
        $hashes = [];

        foreach ($this->files->allFiles($staging) as $file) {
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());
            $hashes[$relative] = hash_file('sha256', $file->getPathname());
        }

        ksort($hashes);
        $checksum = hash('sha256', (string) json_encode($hashes, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $manifest = [
            'schema' => 1,
            'version' => $version,
            'files' => $hashes,
            'checksum' => $checksum,
        ];

        $this->put(
            $staging.'/package-manifest.json',
            (string) json_encode(
                $manifest,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            ).PHP_EOL,
        );

        return $manifest;
    }

    private function writeTransformed(string $source, string $target): void
    {
        if (! $this->files->exists($source)) {
            throw new RuntimeException("Package PHP source 不存在 [{$source}]。 ");
        }

        $contents = str_replace('App\\', self::PACKAGE_NAMESPACE, $this->files->get($source));
        $this->put($target, $contents);
    }

    private function writeStub(string $name, string $target, string $version): void
    {
        $source = base_path('stubs/component-package/'.$name);

        if (! $this->files->exists($source)) {
            throw new RuntimeException("Package stub 不存在 [{$source}]。 ");
        }

        $this->put($target, str_replace('{{ VERSION }}', $version, $this->files->get($source)));
    }

    private function put(string $target, string $contents): void
    {
        $this->files->ensureDirectoryExists(dirname($target));
        $this->files->put($target, $contents);
    }

    private function safeOutputPath(string $output): string
    {
        if (trim($output) === '' || str_contains($output, "\0")) {
            throw new InvalidArgumentException('Package output path 不合法。');
        }

        $path = str_starts_with($output, DIRECTORY_SEPARATOR) ? $output : base_path($output);
        $parts = [];

        foreach (explode(DIRECTORY_SEPARATOR, $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }

            if ($part === '..') {
                array_pop($parts);
            } else {
                $parts[] = $part;
            }
        }

        $normalized = DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $parts);
        $project = rtrim(base_path(), DIRECTORY_SEPARATOR);

        if (! str_starts_with($normalized, $project.DIRECTORY_SEPARATOR)) {
            throw new InvalidArgumentException('Package output 必須位於目前專案內。');
        }

        return $normalized;
    }

    private function assertVersion(string $version): void
    {
        if (! preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $version)) {
            throw new InvalidArgumentException("Package version 不是合法 SemVer [{$version}]。 ");
        }
    }
}
