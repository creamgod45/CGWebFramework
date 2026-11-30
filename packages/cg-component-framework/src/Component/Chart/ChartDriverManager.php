<?php

namespace Cg\ComponentFramework\Component\Chart;

use Cg\ComponentFramework\Component\Chart\Contracts\ChartDriver;
use Cg\ComponentFramework\Component\Chart\Drivers\AmChartsDriver;
use Cg\ComponentFramework\Component\Chart\Drivers\ChartJsDriver;
use Closure;
use InvalidArgumentException;

/**
 * Chart 驅動註冊表（容器 singleton；對外請用 Facade ChartDrivers）。
 *
 *   ChartDrivers::register('echarts', EChartsDriver::class);   // 任何 Service Provider、任何階段
 *   ChartDrivers::replace('amcharts', MyAmChartsDriver::class); // 明確覆蓋既有驅動
 *   Chart::make('x')->driver('echarts');
 *
 * 註冊是「延遲」的：呼叫只把定義排進佇列，第一次需要驅動時（has／names／get）才統一套用，
 * 所以呼叫時間與先後順序都不影響結果。佇列是靜態的，容器重建 manager 也不會遺失。
 *
 * 同名不會被默默覆蓋：重複 register 會丟例外並列出兩處註冊位置；要覆蓋必須用 replace()。
 * 套用順序：內建（amcharts、chartjs）→ config('cg-components.chart.drivers')（視為明確覆蓋）→ 佇列。
 */
final class ChartDriverManager
{
    /** @var list<array{name: string, driver: ChartDriver|Closure|string, replace: bool, origin: string}> */
    private static array $pending = [];

    /** @var array<string, array{factory: Closure(): mixed, origin: string}> */
    private array $definitions = [];

    /** @var array<string, ChartDriver> */
    private array $resolved = [];

    private int $collected = -1;

    private ?string $default = null;

    /** 註冊新驅動；同名已存在（內建、config 或其他呼叫）會丟例外。 */
    public function register(string $name, ChartDriver|Closure|string $driver): static
    {
        self::queue($name, $driver, false);

        return $this;
    }

    /** 明確覆蓋既有驅動（例如換掉內建的 amcharts）。 */
    public function replace(string $name, ChartDriver|Closure|string $driver): static
    {
        self::queue($name, $driver, true);

        return $this;
    }

    /** register() 的舊名稱。 */
    public function extend(string $name, ChartDriver|Closure|string $driver): static
    {
        return $this->register($name, $driver);
    }

    /** 不需要容器也能呼叫（例如 bootstrap 階段）；效果與 register()／replace() 相同。 */
    public static function queue(string $name, ChartDriver|Closure|string $driver, bool $replace = false): void
    {
        if (! preg_match('/^[a-z][a-z0-9-]*$/', $name)) {
            throw new InvalidArgumentException("Chart driver 名稱 [{$name}] 只能是小寫字母、數字與連字號。");
        }

        $origin = self::callSite();

        if (! $replace) {
            foreach (self::$pending as $entry) {
                if ($entry['name'] === $name) {
                    throw new InvalidArgumentException(
                        "Chart driver [{$name}] 重複註冊：已在 {$entry['origin']} 註冊，又在 {$origin} 註冊。要覆蓋請用 replace()。"
                    );
                }
            }
        }

        self::$pending[] = compact('name', 'driver', 'replace', 'origin');
    }

    /** 測試用：清掉所有排隊中的註冊。 */
    public static function forgetRegistrations(): void
    {
        self::$pending = [];
    }

    public function has(string $name): bool
    {
        return isset($this->definitions()[$name]);
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->definitions());
    }

    /** 驅動註冊在哪裡（內建、config 或檔案:行號），除錯用。 */
    public function origin(string $name): ?string
    {
        return $this->definitions()[$name]['origin'] ?? null;
    }

    public function get(string $name): ChartDriver
    {
        $definitions = $this->definitions();

        if (! isset($definitions[$name])) {
            throw new InvalidArgumentException("Chart driver [{$name}] 未註冊（已註冊：".implode('、', array_keys($definitions)).'）。');
        }

        $driver = $this->resolved[$name] ??= ($definitions[$name]['factory'])();

        if (! $driver instanceof ChartDriver) {
            throw new InvalidArgumentException("Chart driver [{$name}] 必須實作 ".ChartDriver::class.'。');
        }

        if ($driver->name() !== $name) {
            throw new InvalidArgumentException("Chart driver 註冊名稱 [{$name}] 與 name() [{$driver->name()}] 不一致。");
        }

        return $driver;
    }

    public function default(): string
    {
        return $this->default ?? (string) config('cg-components.chart.driver', 'amcharts');
    }

    public function setDefault(string $name): static
    {
        $this->default = $name;

        return $this;
    }

    /** @return array<string, array{factory: Closure(): mixed, origin: string}> */
    private function definitions(): array
    {
        if ($this->collected === count(self::$pending)) {
            return $this->definitions;
        }

        $definitions = [
            'amcharts' => ['factory' => fn (): ChartDriver => new AmChartsDriver, 'origin' => 'built-in'],
            'chartjs' => ['factory' => fn (): ChartDriver => new ChartJsDriver, 'origin' => 'built-in'],
        ];

        foreach ((array) config('cg-components.chart.drivers', []) as $name => $class) {
            $definitions[(string) $name] = ['factory' => self::factory($class), 'origin' => 'config(cg-components.chart.drivers)'];
        }

        foreach (self::$pending as $entry) {
            $existing = $definitions[$entry['name']] ?? null;

            if ($existing !== null && ! $entry['replace']) {
                throw new InvalidArgumentException(
                    "Chart driver [{$entry['name']}] 已由 {$existing['origin']} 提供，{$entry['origin']} 不能再 register；要覆蓋請用 replace()。"
                );
            }

            $definitions[$entry['name']] = ['factory' => self::factory($entry['driver']), 'origin' => $entry['origin']];
            unset($this->resolved[$entry['name']]);
        }

        $this->definitions = $definitions;
        $this->collected = count(self::$pending);

        return $definitions;
    }

    /** @return Closure(): mixed */
    private static function factory(ChartDriver|Closure|string $driver): Closure
    {
        return match (true) {
            $driver instanceof ChartDriver => fn (): ChartDriver => $driver,
            $driver instanceof Closure => $driver,
            default => fn (): ChartDriver => app($driver),
        };
    }

    /** 第一個不在註冊表／Facade 內部的呼叫位置。 */
    private static function callSite(): string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12) as $frame) {
            $file = $frame['file'] ?? null;

            if ($file === null || str_contains($file, '/Illuminate/Support/Facades/') || $file === __FILE__
                || str_ends_with($file, '/Facades/ChartDrivers.php')) {
                continue;
            }

            return str_replace(base_path().'/', '', $file).':'.($frame['line'] ?? 0);
        }

        return 'unknown';
    }
}
