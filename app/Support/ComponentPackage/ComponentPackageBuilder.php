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
        'app/Enums/NotifyType.php' => 'src/Enums/NotifyType.php',
        'app/Http/Controllers/Controller.php' => 'src/Http/Controllers/Controller.php',
        'app/Http/LinkerComponents/LinkerComponent.php' => 'src/Http/LinkerComponents/LinkerComponent.php',
        'app/Support/Linker/InstanceStore.php' => 'src/Support/Linker/InstanceStore.php',
        'app/Support/Linker/LinkerAction.php' => 'src/Support/Linker/LinkerAction.php',
        'app/Support/Linker/LinkerAttributes.php' => 'src/Support/Linker/LinkerAttributes.php',
        'app/Support/Linker/LinkerMode.php' => 'src/Support/Linker/LinkerMode.php',
        'app/Support/Linker/LinkerRegistry.php' => 'src/Support/Linker/LinkerRegistry.php',
        'app/Support/Linker/LinkerResponse.php' => 'src/Support/Linker/LinkerResponse.php',
        'app/Support/Linker/StatelessLinkerToken.php' => 'src/Support/Linker/StatelessLinkerToken.php',
        'app/Support/ModalAttributes.php' => 'src/Support/ModalAttributes.php',
        'app/Support/RenderAttributes.php' => 'src/Support/RenderAttributes.php',
        'app/Traits/CanRenderCallSafely.php' => 'src/Traits/CanRenderCallSafely.php',
    ];

    /** @var list<string> */
    private const JAVASCRIPT_FILES = [
        'components.js',
        'modal.js',
        'tabs.js',
        'treeView.js',
        'floating.js',
        'searchInput.js',
        'combobox.js',
        'toggle.js',
        'slider.js',
        'rating.js',
        'colorPicker.js',
        'carousel.js',
        'carouselMath.js',
        'skipLink.js',
        'datePicker.js',
        'dateMath.js',
        'richTextEditor.js',
        'state.js',
        'renderObject.js',
        'debug.js',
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
        foreach (self::JAVASCRIPT_FILES as $file) {
            $source = resource_path('js/'.$file);

            if (! $this->files->exists($source)) {
                throw new RuntimeException("Package JavaScript source 不存在 [{$source}]。 ");
            }

            $this->put($staging.'/resources/js/'.$file, $this->files->get($source));
        }

        $css = $this->files->get(resource_path('css/app.css'));
        $offset = strpos($css, self::CSS_MARKER);

        if ($offset === false) {
            throw new RuntimeException('找不到 Component CSS 邊界 marker。');
        }

        $componentCss = "@source '../views/**/*.blade.php';\n@source '../js/**/*.js';\n\n".substr($css, $offset);
        $this->put($staging.'/resources/css/components.css', $componentCss);
    }

    private function writePackageFiles(string $staging, string $version): void
    {
        $this->writeStub('composer.json.stub', $staging.'/composer.json', $version);
        $this->writeStub('package.json.stub', $staging.'/package.json', $version);
        $this->writeStub('README.md.stub', $staging.'/README.md', $version);
        $this->writeStub('CHANGELOG.md.stub', $staging.'/CHANGELOG.md', $version);
        $this->writeStub('UPGRADE.md.stub', $staging.'/UPGRADE.md', $version);
        $this->writeStub('config.php.stub', $staging.'/config/cg-components.php', $version);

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
