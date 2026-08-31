<?php

namespace App\Console\Commands;

use App\Attributes\Linker\Authorize;
use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Support\Linker\LinkerAction;
use App\Support\Linker\LinkerRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Blade;
use ReflectionClass;
use ReflectionMethod;

/**
 * 把整個 Linker 的暴露面印出來，並檢查 PHP 與 JS 的動作表對不對得起來。
 *
 *   php artisan linker:list
 *   php artisan linker:list --methods
 *
 * 兩個用途：
 *
 *   **稽核** —— 「前端最多能叫伺服器做什麼」「伺服器最多能叫瀏覽器做什麼」
 *   兩個問題各一張表，一個畫面看完，不用 grep。
 *
 *   **開發期擋錯** —— 動作表要與 resources/js/linker/actions.js 一對一。
 *   PHP 定義了 JS 沒實作，症狀是 pipeline 跑到那一步才失敗；JS 實作了
 *   PHP 沒定義，症狀是 LinkerResponse 組不出來直接丟例外。兩種都在這裡
 *   先抓出來，對不上就回非零離開碼，可以掛進 CI。
 */
class LinkerListCommand extends Command
{
    protected $signature = 'linker:list
        {--methods : 連每個元件的 #[Computable] 方法一起列出來}';

    protected $description = 'List linker components and actions, and check PHP/JS action parity';

    public function handle(): int
    {
        if (($directives = $this->missingDirectives()) !== []) {
            /*
             * directive 沒註冊時 Blade 是**安靜**地把 @linker(...) 原樣輸出。
             *
             * 症狀很難認：@linker 與 @renderObject 的參數裡沒有 =，瀏覽器只會
             * 生出一個帶垃圾屬性的元素，畫面看起來完全正常，只是整頁的 linker
             * 都是死的。@linkerBind 因為參數含 =>，HTML parser 會在那裡提早
             * 關掉標籤，於是半個陣列變成畫面上的文字 —— 那是唯一看得見的線索。
             *
             * 所以這一關擋在最前面：directive 沒掛上，底下兩張表印得再漂亮也沒用。
             */
            $this->components->error(
                'Blade directive 沒有註冊：'.implode(' ', $directives)
                .' —— LinkerServiceProvider 沒有載入。'
            );

            $this->components->twoColumnDetail('檢查', 'bootstrap/providers.php 有沒有列 LinkerServiceProvider');
            $this->components->twoColumnDetail('新類別載不到', 'composer dump-autoload');
            $this->components->twoColumnDetail('編譯後的 Blade 是舊的', 'php artisan optimize:clear');

            return self::FAILURE;
        }

        $this->components->info('元件別名表 —— 前端能呼叫哪些元件');
        $this->components->twoColumnDetail('<fg=gray>來源</>', '<fg=gray>app/Providers/LinkerServiceProvider.php</>');

        $this->newLine();
        $this->table(['別名', '類別', '可呼叫的方法', '來源白名單'], $this->components());

        if (! config('linker.strict.referer', true)) {
            $this->components->warn(
                'linker.strict.referer 是關的 —— 所有元件的來源白名單都不檢查。'
            );
        }

        if ($this->option('methods')) {
            $this->methods();
        }

        $this->newLine();
        $this->components->info('動作表 —— 伺服器能叫瀏覽器做什麼');

        $js = $this->registeredInJavascript();
        $php = LinkerAction::all();

        $rows = [];

        foreach ($php as $name => $args) {
            $rows[] = [
                $name,
                $args === [] ? '—' : implode(', ', array_map(
                    fn ($key, $type) => "{$key}:{$type}",
                    array_keys($args),
                    $args
                )),
                in_array($name, $js, true) ? '<fg=green>有</>' : '<fg=red>沒有</>',
            ];
        }

        $this->newLine();
        $this->table(['動作', '參數', 'JS 實作'], $rows);

        return $this->parity(array_keys($php), $js);
    }

    /**
     * @linker 系列的 directive 有沒有真的掛上去。
     *
     * 名稱是**大小寫敏感**的：Blade 用陣列 key 查 customDirectives，
     * 所以 @linkerbind 不等於 @linkerBind，寫錯的那個會安靜地變成純文字。
     *
     * @return array<int, string> 沒註冊的那幾個
     */
    protected function missingDirectives(): array
    {
        $registered = array_keys(Blade::getCustomDirectives());

        return array_values(array_diff(['linker', 'linkerBind'], $registered));
    }

    /** @return array<int, array<int, string>> */
    protected function components(): array
    {
        $rows = [];

        foreach (LinkerRegistry::all() as $alias => $class) {
            /*
             * 白名單是實例方法，所以要 new 一個。建構子是 final 且無參數，
             * 而且這裡不呼叫 mount()，不會寫進 InstanceStore。
             */
            $allowed = (new $class)->allowsRefererUrls();

            $rows[] = [
                $alias,
                $class,
                (string) count($this->computableMethods($class)),
                $allowed === [] ? '<fg=yellow>不設限</>' : implode(' ', $allowed),
            ];
        }

        return $rows;
    }

    protected function methods(): void
    {
        foreach (LinkerRegistry::all() as $alias => $class) {
            $this->newLine();
            $this->components->info($alias);

            foreach ($this->computableMethods($class) as $method) {
                $validate = $this->attribute($method, Validate::class);
                $authorize = $this->attribute($method, Authorize::class);

                $notes = [];

                // 沒有 #[Validate] 的方法收不到任何參數 —— 這件事要看得出來
                $notes[] = $validate === null
                    ? '<fg=yellow>不收參數</>'
                    : implode(' ', array_keys($validate->rules));

                if ($authorize !== null) {
                    $notes[] = '<fg=cyan>@'.$authorize->ability.'</>';
                }

                $this->components->twoColumnDetail($method->getName(), implode('  ', $notes));
            }
        }
    }

    /** @return array<int, ReflectionMethod> */
    protected function computableMethods(string $class): array
    {
        return array_values(array_filter(
            (new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC),
            fn (ReflectionMethod $method) => $method->getAttributes(Computable::class) !== []
        ));
    }

    /** @template T @param class-string<T> $attribute @return T|null */
    protected function attribute(ReflectionMethod $method, string $attribute): ?object
    {
        $found = $method->getAttributes($attribute);

        return $found === [] ? null : $found[0]->newInstance();
    }

    /**
     * 從 actions.js 抓出所有 register('name', …) 的名字。
     *
     * 用 regex 而不是跑 node：這支指令要在只有 PHP 的環境（CI、容器）也能跑。
     * 代價是註解掉的 register() 也會被算進去 —— 那種情況本來就該修掉。
     *
     * @return array<int, string>
     */
    protected function registeredInJavascript(): array
    {
        $path = resource_path('js/linker/actions.js');

        if (! is_file($path)) {
            $this->components->warn("找不到 {$path}，跳過一對一檢查。");

            return [];
        }

        preg_match_all(
            "/(?<![\\w.])register\\(\\s*'([^']+)'/",
            (string) file_get_contents($path),
            $matches
        );

        return array_values(array_unique($matches[1] ?? []));
    }

    /**
     * @param  array<int, string>  $php
     * @param  array<int, string>  $js
     */
    protected function parity(array $php, array $js): int
    {
        $missingInJs = array_diff($php, $js);
        $missingInPhp = array_diff($js, $php);

        if ($missingInJs === [] && $missingInPhp === []) {
            $this->newLine();
            $this->components->info('PHP 與 JS 的動作表一對一。');

            return self::SUCCESS;
        }

        $this->newLine();

        foreach ($missingInJs as $name) {
            $this->components->error("{$name}：PHP 有定義，resources/js/linker/actions.js 沒有實作。");
        }

        foreach ($missingInPhp as $name) {
            $this->components->error("{$name}：JS 有實作，LinkerServiceProvider 沒有定義參數規格。");
        }

        $this->components->twoColumnDetail('修法', 'php artisan make:linker-action <name> <key:type…>');

        return self::FAILURE;
    }
}
