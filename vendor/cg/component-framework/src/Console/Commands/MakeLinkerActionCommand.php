<?php

namespace Cg\ComponentFramework\Console\Commands;

use Cg\ComponentFramework\Support\Linker\LinkerAction;
use Cg\ComponentFramework\Support\Linker\LinkerScaffold;
use Cg\ComponentFramework\Support\Linker\RegistrationWriter;
use Illuminate\Console\Command;

/**
 * 建立一個具名動作，**同時**寫進 PHP 的參數規格與 JS 的實作。
 *
 *   php artisan make:linker-action ui.spinner target:string on:bool?
 *   php artisan make:linker-action dom.blink target:string --dry-run
 *
 * 「新增能力要動兩個檔案」這個摩擦力是刻意的 —— 這支指令不是來繞過它的，
 * 是來確保兩邊**一次寫對**。少一邊的症狀是執行期才在 console 看到
 * 「沒有註冊的 linker 動作」，那時已經離開發很遠了。
 */
class MakeLinkerActionCommand extends Command
{
    protected $signature = 'make:linker-action
        {name : 動作名稱，namespace.action 形式，例如 ui.spinner}
        {args?* : 參數規格，key:type，型別後面加 ? 代表可省略}
        {--dry-run : 只印出會做什麼，不寫任何檔案}';

    protected $description = 'Scaffold a named linker action on both the PHP and JS side';

    public function handle(): int
    {
        $name = trim((string) $this->argument('name'));

        // 與 LinkerAction::define() 同一條規則
        if (! preg_match('/^[a-z][a-z0-9]*\.[a-z][a-zA-Z0-9]*$/', $name)) {
            $this->components->error("動作名稱要用 namespace.action 形式（小寫命名空間 + 點）：{$name}");

            return self::FAILURE;
        }

        $args = $this->parseArgs();

        if ($args === null) {
            return self::FAILURE;
        }

        $spec = $args === []
            ? '[]'
            : '['.implode(', ', array_map(
                fn (string $key, string $type) => "'{$key}' => '{$type}'",
                array_keys($args),
                $args
            )).']';

        $php = "'{$name}' => {$spec},";
        $js = $this->javascript($name, $spec);

        if ($js === null) {
            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->components->info('--dry-run：什麼都沒寫。實際會做的是：');
            $this->components->twoColumnDetail('LinkerServiceProvider', $php);
            $this->line($js);

            return self::SUCCESS;
        }

        $provider = app_path('Providers/LinkerServiceProvider.php');
        $actions = LinkerScaffold::applicationActions();

        $phpResult = (new RegistrationWriter($provider))
            ->insertBefore('// make:linker-action', $php, "'{$name}' =>");

        $jsResult = (new RegistrationWriter($actions))
            ->insertBefore('// make:linker-action', $js, "register('{$name}'");

        $this->report('PHP 參數規格', $provider, $phpResult, $php);
        $this->report('JS 實作', $actions, $jsResult, $js);

        /*
         * 只寫進去一邊比兩邊都沒寫更糟：PHP 有、JS 沒有的話，
         * assertCallable() 會過，pipeline 跑到那一步才失敗。
         */
        if ($phpResult === RegistrationWriter::MISSING_MARKER || $jsResult === RegistrationWriter::MISSING_MARKER) {
            $this->components->warn('兩邊要一對一。用 php artisan linker:list 確認。');

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('下一步', '把 TODO 補完，然後 php artisan linker:list');

        return self::SUCCESS;
    }

    /**
     * 'target:string' 'on:bool?' → ['target' => 'string', 'on' => 'bool?']
     *
     * @return array<string, string>|null null 代表格式不對，已經報過錯
     */
    protected function parseArgs(): ?array
    {
        $out = [];

        foreach ((array) $this->argument('args') as $raw) {
            if (! str_contains((string) $raw, ':')) {
                $this->components->error("參數要寫成 key:type，收到：{$raw}");

                return null;
            }

            [$key, $type] = explode(':', (string) $raw, 2);
            $key = trim($key);
            $type = trim($type);

            if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $key)) {
                $this->components->error("參數名不合法：{$key}");

                return null;
            }

            if (! in_array(rtrim($type, '?'), LinkerAction::TYPES, true)) {
                $this->components->error(
                    "不認得的型別 {$type}（可用：".implode(' ', LinkerAction::TYPES).'，後面加 ? 代表可省略）'
                );

                return null;
            }

            $out[$key] = $type;
        }

        return $out;
    }

    protected function javascript(string $name, string $spec): ?string
    {
        $stub = LinkerScaffold::stub('linker.action.js.stub');

        if (! is_file($stub)) {
            $this->components->error("找不到樣板：{$stub}");

            return null;
        }

        return str_replace(
            ['{{ name }}', '{{ spec }}'],
            [$name, $spec],
            rtrim((string) file_get_contents($stub))
        );
    }

    protected function report(string $label, string $path, string $result, string $line): void
    {
        $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);

        match ($result) {
            RegistrationWriter::CREATED => $this->components->twoColumnDetail($label, $relative),
            RegistrationWriter::EXISTS => $this->components->twoColumnDetail($label, "{$relative}（已經有了，沒有動）"),
            default => $this->markerMissing($label, $relative, $line),
        };
    }

    protected function markerMissing(string $label, string $relative, string $line): void
    {
        $this->components->warn("{$label}：在 {$relative} 找不到 \"make:linker-action\" 標記，沒有自動寫入。");
        $this->line($line);
    }
}
