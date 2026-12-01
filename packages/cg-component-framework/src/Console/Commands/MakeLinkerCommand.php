<?php

namespace Cg\ComponentFramework\Console\Commands;

use Cg\ComponentFramework\Support\Linker\LinkerScaffold;
use Cg\ComponentFramework\Support\Linker\RegistrationWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * 建立一個 Linker 元件，並把別名寫進 LinkerServiceProvider。
 *
 *   php artisan make:linker Order
 *   php artisan make:linker Order --alias=purchaseOrder
 *   php artisan make:linker Order --dry-run
 *
 * 為什麼不是「自動掃描目錄註冊」：別名表就是「前端能呼叫哪些元件」的完整
 * 答案，自動掃描會讓那個問題沒有單一答案 —— 放一個檔案進去就等於開一扇門。
 * 這支指令只是幫你把那一行寫對，表還是手上那一張。
 */
class MakeLinkerCommand extends Command
{
    protected $signature = 'make:linker
        {name : 元件名稱，例如 Order 或 OrderLinker}
        {--alias= : 前端用的別名，預設是名稱的 camelCase}
        {--force : 覆蓋已經存在的檔案}
        {--dry-run : 只印出會做什麼，不寫任何檔案}';

    protected $description = 'Create a Linker component and register its alias';

    public function handle(): int
    {
        $base = Str::studly(preg_replace('/Linker$/', '', trim($this->argument('name'))) ?? '');

        if ($base === '') {
            $this->components->error('名稱不能是空的。');

            return self::FAILURE;
        }

        $class = $base.'Linker';
        $alias = (string) ($this->option('alias') ?: Str::camel($base));

        // 與 LinkerRegistry::register() 同一條規則，讓錯誤在這裡就出現
        if (! preg_match('/^[a-z][a-zA-Z0-9]*$/', $alias)) {
            $this->components->error("別名要用 camelCase：{$alias}");

            return self::FAILURE;
        }

        $path = app_path('Http/LinkerComponents/'.$class.'.php');
        $stub = LinkerScaffold::stub('linker.component.stub');

        if (! is_file($stub)) {
            $this->components->error("找不到樣板：{$stub}");

            return self::FAILURE;
        }

        if (is_file($path) && ! $this->option('force')) {
            $this->components->error("{$class} 已經存在。要覆蓋請加 --force。");

            return self::FAILURE;
        }

        $namespace = LinkerScaffold::componentNamespace();

        $contents = str_replace(
            ['{{ namespace }}', '{{ framework }}', '{{ class }}', '{{ alias }}'],
            [$namespace, LinkerScaffold::frameworkNamespace(), $class, $alias],
            (string) file_get_contents($stub)
        );

        // 產生器寫的那一行用完整命名空間：不用去動 provider 的 use 區塊，
        // 也就不會跟 pint 的 import 排序打架
        $registration = "'{$alias}' => \\{$namespace}\\{$class}::class,";

        if ($this->option('dry-run')) {
            $this->components->info('--dry-run：什麼都沒寫。實際會做的是：');
            $this->components->twoColumnDetail('建立', $this->relative($path));
            $this->components->twoColumnDetail('註冊', $registration);

            return self::SUCCESS;
        }

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, $contents);

        $this->components->info("已建立 {$this->relative($path)}");

        return $this->register($alias, $registration);
    }

    protected function register(string $alias, string $registration): int
    {
        $provider = app_path('Providers/LinkerServiceProvider.php');

        // 別名不含點，動作名一定含點，所以這個 needle 不會誤中動作表
        $result = (new RegistrationWriter($provider))
            ->insertBefore('// make:linker', $registration, "'{$alias}' =>");

        return match ($result) {
            RegistrationWriter::CREATED => $this->done("已註冊別名 {$alias}"),
            RegistrationWriter::EXISTS => $this->done("別名 {$alias} 已經註冊過，沒有動 provider"),
            default => $this->manual($provider, $registration),
        };
    }

    protected function done(string $message): int
    {
        $this->components->info($message);
        $this->components->twoColumnDetail('下一步', 'php artisan linker:list');

        return self::SUCCESS;
    }

    /** 找不到標記就不猜位置。印出該貼的東西，讓人自己決定貼哪裡 */
    protected function manual(string $provider, string $registration): int
    {
        $this->components->warn(
            '在 '.$this->relative($provider).' 找不到 "// make:linker" 標記，沒有自動註冊。'
        );
        $this->components->twoColumnDetail('請自己貼進 registerComponents()', $registration);

        return self::SUCCESS;
    }

    protected function relative(string $path): string
    {
        return str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);
    }
}
