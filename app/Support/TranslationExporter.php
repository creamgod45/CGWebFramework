<?php

namespace App\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Lang;

/**
 * 把 lang/{locale}/*.php 導出成前端可用的巢狀陣列。
 *
 * 有 bootstrap/cache/lang.php 就吃 cache，翻譯改了也不會自動刷新，
 * 要跑 `php artisan lang:cache` 或 `lang:clear`（已掛在 optimize / optimize:clear）。
 */
class TranslationExporter
{
    /** 單次請求內的記憶，避免同一頁多次 include 重複計算 */
    protected ?array $memo = null;

    public function __construct(
        protected Application $app,
        protected Filesystem $files,
    ) {
    }

    public function path(): string
    {
        return $this->app->bootstrapPath('cache/lang.php');
    }

    public function isCached(): bool
    {
        return $this->files->exists($this->path());
    }

    /**
     * 取得指定語系、指定群組的翻譯。
     *
     * @param  array<int, string>|string  $groups  群組名稱陣列，或 '*' 代表全部
     */
    public function export(?string $locale = null, array|string $groups = ['view']): array
    {
        $locale ??= $this->app->getLocale();

        $lines = $this->all()[$locale] ?? $this->buildLocale($locale);

        if ($groups === '*' || in_array('*', (array) $groups, true)) {
            return $lines;
        }

        return array_intersect_key($lines, array_flip((array) $groups));
    }

    /** 全語系翻譯，優先讀 cache */
    public function all(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        if ($this->isCached()) {
            $cached = require $this->path();

            if (is_array($cached)) {
                return $this->memo = $cached;
            }
        }

        return $this->memo = $this->build();
    }

    /** 重新從 lang 檔算出全語系翻譯 */
    public function build(): array
    {
        $lines = [];

        foreach ($this->locales() as $locale) {
            $lines[$locale] = $this->buildLocale($locale);
        }

        return $lines;
    }

    public function buildLocale(string $locale): array
    {
        $fallback = $this->app->getFallbackLocale();
        $lines = [];

        foreach ($this->groups() as $group) {
            // 先鋪 fallback 再蓋上目標語系，缺漏的 key 才不會變空字串
            $merged = array_replace_recursive(
                (array) Lang::get($group, [], $fallback),
                (array) Lang::get($group, [], $locale),
            );

            // Lang::get() 查無檔案時會原樣回傳 group 名稱
            if ($merged === [] || $merged === [$group]) {
                continue;
            }

            $lines[$group] = $merged;
        }

        return $lines;
    }

    /** lang/ 底下的語系目錄 */
    public function locales(): array
    {
        if (! $this->files->isDirectory($this->app->langPath())) {
            return [$this->app->getFallbackLocale()];
        }

        return collect($this->files->directories($this->app->langPath()))
            ->map(fn (string $dir) => basename($dir))
            ->values()
            ->all();
    }

    /** 以 fallback 語系目錄為準的群組清單 */
    public function groups(): array
    {
        $path = $this->app->langPath($this->app->getFallbackLocale());

        if (! $this->files->isDirectory($path)) {
            return [];
        }

        return collect($this->files->files($path))
            ->filter(fn ($file) => $file->getExtension() === 'php')
            ->map(fn ($file) => $file->getBasename('.php'))
            ->values()
            ->all();
    }

    /** 寫入 cache 檔 */
    public function cache(): array
    {
        $lines = $this->build();

        $this->files->ensureDirectoryExists(dirname($this->path()));
        $this->files->put(
            $this->path(),
            '<?php return '.var_export($lines, true).';'.PHP_EOL
        );

        $this->memo = $lines;

        return $lines;
    }

    /** 刪除 cache 檔 */
    public function clear(): bool
    {
        $this->memo = null;

        if (! $this->isCached()) {
            return false;
        }

        return $this->files->delete($this->path());
    }
}
