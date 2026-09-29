<?php

namespace App\Console\Commands;

use App\Component\Catalog\ComponentApiSnapshot;
use App\Component\Catalog\ComponentCatalog;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;

final class ComponentSnapshotCommand extends Command
{
    protected $signature = 'component:snapshot
        {path=docs/Component/api-snapshot.json : Snapshot path inside this project}
        {--check : Fail when the stored snapshot differs}
        {--force : Replace an existing snapshot}
        {--stdout : Print snapshot without writing}';

    protected $description = 'Create or verify the public Component Catalog API signature snapshot';

    public function handle(
        ComponentCatalog $catalog,
        ComponentApiSnapshot $snapshot,
        Filesystem $files,
    ): int {
        try {
            $path = $this->path((string) $this->argument('path'));
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $json = (string) json_encode(
            $snapshot->generate($catalog),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ).PHP_EOL;

        if ($this->option('stdout')) {
            $this->line($json);

            return self::SUCCESS;
        }

        if ($this->option('check')) {
            if (! $files->exists($path) || $files->get($path) !== $json) {
                $this->components->error('Component API snapshot 已漂移；請檢查 breaking change 後重新產生。');

                return self::FAILURE;
            }

            $this->components->info('Component API snapshot is current.');

            return self::SUCCESS;
        }

        if ($files->exists($path) && ! $this->option('force')) {
            $this->components->error('Snapshot 已存在；確認 API 變更後使用 --force。');

            return self::FAILURE;
        }

        $files->ensureDirectoryExists(dirname($path));
        $files->put($path, $json);
        $this->components->info('已寫入 '.$this->relative($path));

        return self::SUCCESS;
    }

    private function path(string $path): string
    {
        if (! str_ends_with($path, '.json') || str_contains($path, "\0")) {
            throw new InvalidArgumentException('API snapshot path 必須是專案內的 .json 檔案。');
        }

        $absolute = str_starts_with($path, DIRECTORY_SEPARATOR) ? $path : base_path($path);
        $project = rtrim(base_path(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        if (! str_starts_with($absolute, $project) || str_contains($absolute, '..')) {
            throw new InvalidArgumentException('API snapshot path 必須位於目前專案內。');
        }

        return $absolute;
    }

    private function relative(string $path): string
    {
        return str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);
    }
}
