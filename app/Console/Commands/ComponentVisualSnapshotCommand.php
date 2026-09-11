<?php

namespace App\Console\Commands;

use App\Component\Catalog\ComponentVisualSnapshot;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;

final class ComponentVisualSnapshotCommand extends Command
{
    protected $signature = 'component:visual-snapshot
        {path=tests/Snapshots/ComponentShowcase : Baseline directory inside this project}
        {--check : Fail when HTML or Component CSS differs}
        {--force : Replace an existing baseline}';

    protected $description = 'Create or verify deterministic showcase HTML and Component CSS baselines';

    public function handle(ComponentVisualSnapshot $snapshot, Filesystem $files): int
    {
        try {
            $path = $this->path((string) $this->argument('path'));
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $generated = $snapshot->generate();
        $expected = $this->files($generated);

        if ($this->option('check')) {
            foreach ($expected as $file => $contents) {
                $target = $path.'/'.$file;
                if (! $files->exists($target) || $files->get($target) !== $contents) {
                    $this->components->error("Visual baseline 已漂移 [{$file}]。 ");

                    return self::FAILURE;
                }
            }

            $actualFiles = $files->exists($path)
                ? array_map(static fn ($file): string => $file->getRelativePathname(), $files->allFiles($path))
                : [];
            sort($actualFiles);
            $expectedFiles = array_keys($expected);
            sort($expectedFiles);

            if ($actualFiles !== $expectedFiles) {
                $this->components->error('Visual baseline 含有未預期或過期檔案。');

                return self::FAILURE;
            }

            $this->components->info('Component visual baseline is current.');

            return self::SUCCESS;
        }

        if ($files->exists($path) && ! $this->option('force')) {
            $this->components->error('Visual baseline 已存在；確認輸出變更後使用 --force。');

            return self::FAILURE;
        }

        if ($files->exists($path)) {
            $files->deleteDirectory($path);
        }
        $files->ensureDirectoryExists($path);

        foreach ($expected as $file => $contents) {
            $files->put($path.'/'.$file, $contents);
        }

        $this->components->info('已寫入 4 pages + manifest：'.$this->relative($path));

        return self::SUCCESS;
    }

    /** @param array{manifest: array<string, mixed>, pages: array<string, string>} $generated
     * @return array<string, string>
     */
    private function files(array $generated): array
    {
        $files = [];
        foreach ($generated['pages'] as $page => $html) {
            $files[$page.'.html'] = $html;
        }
        $files['manifest.json'] = (string) json_encode(
            $generated['manifest'],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ).PHP_EOL;

        ksort($files);

        return $files;
    }

    private function path(string $path): string
    {
        if (trim($path) === '' || str_contains($path, "\0")) {
            throw new InvalidArgumentException('Visual baseline path 不合法。');
        }

        $absolute = str_starts_with($path, DIRECTORY_SEPARATOR) ? $path : base_path($path);
        $project = rtrim(base_path(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        if (! str_starts_with($absolute, $project) || str_contains($absolute, '..')) {
            throw new InvalidArgumentException('Visual baseline path 必須位於目前專案內。');
        }

        return rtrim($absolute, DIRECTORY_SEPARATOR);
    }

    private function relative(string $path): string
    {
        return str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);
    }
}
