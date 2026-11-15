<?php

namespace App\Component\Chart;

use App\Component\Chart\Contracts\ChartDriver;
use App\Component\Chart\Drivers\AmChartsDriver;
use App\Component\Chart\Drivers\ChartJsDriver;
use Closure;
use InvalidArgumentException;

/**
 * Chart 驅動註冊表（容器 singleton）。
 *
 *   app(ChartDriverManager::class)->extend('echarts', fn () => new EChartsDriver);
 *   // 或在 config/cg-components.php 的 chart.drivers 填 'echarts' => EChartsDriver::class
 *   Chart::make('x')->driver('echarts');
 */
final class ChartDriverManager
{
    /** @var array<string, Closure(): ChartDriver> */
    private array $factories = [];

    /** @var array<string, ChartDriver> */
    private array $resolved = [];

    private ?string $default = null;

    public function __construct()
    {
        $this->extend('amcharts', fn (): ChartDriver => new AmChartsDriver);
        $this->extend('chartjs', fn (): ChartDriver => new ChartJsDriver);

        foreach ((array) config('cg-components.chart.drivers', []) as $name => $class) {
            $this->extend((string) $name, fn (): ChartDriver => app($class));
        }
    }

    /** @param  Closure(): ChartDriver  $factory */
    public function extend(string $name, Closure $factory): static
    {
        $this->factories[$name] = $factory;
        unset($this->resolved[$name]);

        return $this;
    }

    public function has(string $name): bool
    {
        return isset($this->factories[$name]);
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->factories);
    }

    public function get(string $name): ChartDriver
    {
        if (! isset($this->factories[$name])) {
            throw new InvalidArgumentException("Chart driver [{$name}] 未註冊（已註冊：".implode('、', $this->names()).'）。');
        }

        $driver = $this->resolved[$name] ??= ($this->factories[$name])();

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
}
