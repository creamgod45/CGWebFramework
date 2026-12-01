<?php

namespace Cg\ComponentFramework\Console\Commands;

use Cg\ComponentFramework\Attributes\Linker\Authorize;
use Cg\ComponentFramework\Attributes\Linker\Computable;
use Cg\ComponentFramework\Attributes\Linker\RequiresAuth;
use Cg\ComponentFramework\Attributes\Linker\RequiresVerified;
use Cg\ComponentFramework\Attributes\Linker\Validate;
use Cg\ComponentFramework\Http\LinkerComponents\LinkerComponent;
use Cg\ComponentFramework\Support\Linker\LinkerAction;
use Cg\ComponentFramework\Support\Linker\LinkerRegistry;
use Cg\ComponentFramework\Support\Linker\LinkerScaffold;
use Cg\ComponentFramework\Support\Linker\StatelessLinkerToken;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionMethod;
use Throwable;

/**
 * 把整個 Linker 的暴露面印出來，並檢查 PHP 與 JS 的動作表對不對得起來。
 *
 *   php artisan linker:list
 *   php artisan linker:list --methods
 *   php artisan linker:list --health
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
        {--methods : 連每個元件的 #[Computable] 方法一起列出來}
        {--health : 執行設定、路由與本機 cache store 健康檢查}
        {--health-user= : 用明確提供的 user id 驗證 Stateless 簽章產生}
        {--allow-network-cache : 明確允許 --health 連線檢查 Redis 等網路 cache store}';

    protected $description = 'List linker components and actions, and check PHP/JS action parity';

    public function handle(): int
    {
        if (($this->option('allow-network-cache') || $this->option('health-user') !== null)
            && ! $this->option('health')) {
            $this->components->error('--allow-network-cache 與 --health-user 只能搭配 --health。');

            return self::FAILURE;
        }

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
        $this->table(['別名', '類別', '模式', '可呼叫的方法', '來源白名單'], $this->components());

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

        $parity = $this->parity(array_keys($php), $js);
        $health = $this->option('health') ? $this->health() : self::SUCCESS;

        return $parity === self::SUCCESS && $health === self::SUCCESS
            ? self::SUCCESS
            : self::FAILURE;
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
            $refererMethod = (new ReflectionClass($class))->getMethod('allowsRefererUrls');
            $hasCustomRefererPolicy = $refererMethod->getDeclaringClass()->getName() !== LinkerComponent::class;

            $rows[] = [
                $alias,
                $class,
                LinkerRegistry::mode($alias)->value ?? '<fg=red>未知</>',
                (string) count($this->computableMethods($class)),
                $hasCustomRefererPolicy ? '<fg=cyan>執行期自訂</>' : '<fg=yellow>不設限</>',
            ];
        }

        return $rows;
    }

    protected function methods(): void
    {
        foreach (LinkerRegistry::all() as $alias => $class) {
            $this->newLine();
            $this->components->info($alias);

            $classRules = $class::classAccessRules();

            if ($classRules !== []) {
                $this->components->twoColumnDetail('<fg=gray>（類別層級，所有方法都要過）</>', $this->accessNotes($classRules));
            }

            foreach ($this->computableMethods($class) as $method) {
                $validate = $this->attribute($method, Validate::class);

                $notes = [];

                // 沒有 #[Validate] 的方法收不到任何參數 —— 這件事要看得出來
                $notes[] = $validate === null
                    ? '<fg=yellow>不收參數</>'
                    : implode(' ', array_keys($validate->rules));

                // 實際生效的規則（類別 + 方法），跟 dispatch 走同一支 accessRules()
                $rules = $class::accessRules($method);

                if ($rules !== []) {
                    $notes[] = $this->accessNotes($rules);
                }

                $this->components->twoColumnDetail($method->getName(), implode('  ', $notes));
            }
        }
    }

    /** #[RequiresAuth] → @auth、#[RequiresVerified] → @verified、#[Authorize('x')] → @x */
    protected function accessNotes(array $rules): string
    {
        return '<fg=cyan>'.implode(' ', array_map(fn (object $rule) => match (true) {
            $rule instanceof RequiresAuth => '@auth',
            $rule instanceof RequiresVerified => '@verified',
            $rule instanceof Authorize => '@'.$rule->ability,
            default => get_debug_type($rule),
        }, $rules)).'</>';
    }

    /** @return array<int, ReflectionMethod> */
    protected function computableMethods(string $class): array
    {
        return array_values(array_filter(
            (new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC),
            fn (ReflectionMethod $method) => $method->getAttributes(Computable::class) !== []
        ));
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $attribute
     * @return T|null
     */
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
        $files = LinkerScaffold::actionFiles();

        if ($files === []) {
            $this->components->warn('找不到 '.LinkerScaffold::applicationActions().'，跳過一對一檢查。');

            return [];
        }

        $names = [];

        // 打包成套件後有兩份：vendor 裡的內建動作，與專案自己的 resources/js/linker/actions.js
        foreach ($files as $path) {
            preg_match_all(
                "/(?<![\\w.])register\\(\\s*'([^']+)'/",
                (string) file_get_contents($path),
                $matches
            );

            array_push($names, ...$matches[1]);
        }

        return array_values(array_unique($names));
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

    protected function health(): int
    {
        $this->newLine();
        $this->components->info('Linker health —— 只在明確傳入 --health 時執行');

        if (! $this->validLifetimes()) {
            $this->components->error('生命週期設定無效；未存取 cache store。');

            return self::FAILURE;
        }

        if (! $this->validStatelessRoute()) {
            return self::FAILURE;
        }

        if (! $this->validExplicitStatelessToken()) {
            return self::FAILURE;
        }

        return $this->cacheHealth();
    }

    protected function validLifetimes(): bool
    {
        $statefulIdle = (int) config('linker.stateful.idle_minutes');
        $statefulRenew = (int) config('linker.stateful.renew_interval_seconds');
        $statefulMax = (int) config('linker.stateful.max_lifetime_minutes');
        $lockSeconds = (int) config('linker.stateful.lock_seconds');
        $lockWait = (int) config('linker.stateful.lock_wait_seconds');
        $phpMaxExecutionSeconds = (int) ini_get('max_execution_time');
        $statelessIdle = (int) config('linker.stateless.idle_minutes');
        $statelessMax = (int) config('linker.stateless.max_lifetime_minutes');

        $checks = [
            'Stateful idle > 0' => $statefulIdle > 0,
            'Stateful max lifetime > 0' => $statefulMax > 0,
            'Stateful idle <= max lifetime' => $statefulIdle <= $statefulMax,
            'Stateful renew interval >= 0' => $statefulRenew >= 0,
            'Stateful renew interval < idle window' => $statefulRenew < $statefulIdle * 60,
            'Stateful lock lease > 0' => $lockSeconds > 0,
            'Stateful lock wait >= 0' => $lockWait >= 0,
            'Stateful lock wait < lease' => $lockWait < $lockSeconds,
            'Stateful lock lease > PHP max execution time' => $phpMaxExecutionSeconds <= 0
                || $lockSeconds > $phpMaxExecutionSeconds,
            'Stateless idle > 0' => $statelessIdle > 0,
            'Stateless max lifetime > 0' => $statelessMax > 0,
            'Stateless idle <= max lifetime' => $statelessIdle <= $statelessMax,
        ];

        foreach ($checks as $label => $passed) {
            $this->healthResult($label, $passed);
        }

        return ! in_array(false, $checks, true);
    }

    protected function validStatelessRoute(): bool
    {
        $route = Route::getRoutes()->getByName(StatelessLinkerToken::ROUTE_NAME);
        $passed = $route !== null
            && in_array('POST', $route->methods(), true)
            && in_array('alias', $route->parameterNames(), true);

        $this->healthResult('Stateless route', $passed);

        return $passed;
    }

    protected function validExplicitStatelessToken(): bool
    {
        $value = $this->option('health-user');

        if ($value === null) {
            $this->components->twoColumnDetail('Stateless signed URL', 'SKIP（未提供 --health-user；未查詢或建立使用者）');

            return true;
        }

        if (! ctype_digit($value) || (int) $value < 1) {
            $this->healthResult('Stateless signed URL', false, '--health-user 必須是正整數');

            return false;
        }

        $alias = $this->firstStatelessAlias();

        if ($alias === null) {
            $this->components->twoColumnDetail('Stateless signed URL', 'SKIP（沒有註冊的 Stateless 元件）');

            return true;
        }

        try {
            $url = StatelessLinkerToken::issue($alias, (int) $value);
            $request = Request::create($url, 'POST');
            $passed = URL::hasValidSignature($request);
        } catch (Throwable $exception) {
            $this->healthResult('Stateless signed URL', false, $exception::class);

            return false;
        }

        $this->healthResult("Stateless signed URL for user #{$value}", $passed);

        return $passed;
    }

    protected function firstStatelessAlias(): ?string
    {
        foreach (array_keys(LinkerRegistry::all()) as $alias) {
            if (LinkerRegistry::mode($alias)?->value === 'stateless') {
                return $alias;
            }
        }

        return null;
    }

    protected function cacheHealth(): int
    {
        $storeName = config('linker.store') ?: config('cache.default');
        $driver = config("cache.stores.{$storeName}.driver");

        $this->components->twoColumnDetail('Stateful cache', "store={$storeName} driver=".($driver ?: '未知'));

        if (! is_string($driver) || $driver === '') {
            $this->healthResult('Cache configuration', false, '找不到 store driver');

            return self::FAILURE;
        }

        if (! in_array($driver, ['array', 'file', 'null'], true) && ! $this->option('allow-network-cache')) {
            $this->components->warn(
                'SKIP：此 store 可能建立外部連線。由操作者確認後加 --allow-network-cache；本次未連線。'
            );

            return self::FAILURE;
        }

        if (! in_array($driver, ['array', 'file', 'null'], true)) {
            $this->components->warn('即將連線檢查已設定的外部 cache store；不會 flush。');
        }

        $key = 'linker:health:'.Str::uuid();
        $lockName = $key.':lock';
        $repository = null;
        $lock = null;
        $locked = false;
        $written = false;
        $result = self::FAILURE;

        try {
            $repository = Cache::store($storeName);
            $store = $repository->getStore();
            $supportsLocks = $store instanceof LockProvider;
            $this->healthResult(
                'Atomic lock provider',
                $supportsLocks,
                $supportsLocks ? '' : 'unsupported lock provider',
            );

            if (! $supportsLocks) {
                $result = self::FAILURE;
            } else {
                $written = (bool) $repository->put($key, 'ok', 10);
                $readable = $written && $repository->get($key) === 'ok';
                $this->healthResult('Cache read/write', $readable);

                $lock = $store->lock($lockName, 10);
                $locked = (bool) $lock->get();
                $this->healthResult('Atomic lock', $locked, $locked ? '' : 'lock contention');

                $result = $readable && $locked ? self::SUCCESS : self::FAILURE;
            }
        } catch (Throwable $exception) {
            $this->healthResult('Cache probe', false, $this->safeCacheFailure($exception));
        } finally {
            try {
                if ($locked) {
                    $lock->release();
                }

                if ($written) {
                    $repository?->forget($key);
                }
            } catch (Throwable $exception) {
                $this->components->warn('隔離 probe 清理失敗：'.$exception::class.'；key 最多保留 10 秒。');
                $result = self::FAILURE;
            }
        }

        return $result;
    }

    protected function safeCacheFailure(Throwable $exception): string
    {
        $message = mb_strtolower($exception->getMessage());

        if (str_contains($message, 'noauth')
            || str_contains($message, 'wrongpass')
            || str_contains($message, 'authentication')) {
            return 'authentication failed';
        }

        if (str_contains($message, 'connection refused')
            || str_contains($message, 'connection lost')
            || str_contains($message, 'connection reset by peer')
            || str_contains($message, 'connection timed out')
            || str_contains($message, 'getaddrinfo')
            || str_contains($message, 'read error on connection')
            || str_contains($message, 'server went away')) {
            return 'connection unavailable';
        }

        return 'cache probe failed ('.class_basename($exception).')';
    }

    protected function healthResult(string $label, bool $passed, string $detail = ''): void
    {
        $status = $passed ? '<fg=green>PASS</>' : '<fg=red>FAIL</>';
        $value = $detail === '' ? $status : "{$status}  {$detail}";

        $this->components->twoColumnDetail($label, $value);
    }
}
