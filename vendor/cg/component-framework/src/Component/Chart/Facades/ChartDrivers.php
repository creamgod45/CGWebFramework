<?php

namespace Cg\ComponentFramework\Component\Chart\Facades;

use Cg\ComponentFramework\Component\Chart\ChartDriverManager;
use Cg\ComponentFramework\Component\Chart\Contracts\ChartDriver;
use Closure;
use Illuminate\Support\Facades\Facade;

/**
 * Chart 驅動註冊。可在任何 Service Provider 的 register()／boot() 呼叫，
 * 註冊會排隊、在第一次使用驅動時統一套用；同名不會被默默覆蓋。
 *
 *   ChartDrivers::register('echarts', EChartsDriver::class);
 *   ChartDrivers::replace('amcharts', fn () => new MyAmChartsDriver);
 *
 * @method static ChartDriverManager register(string $name, ChartDriver|Closure|string $driver)
 * @method static ChartDriverManager replace(string $name, ChartDriver|Closure|string $driver)
 * @method static bool has(string $name)
 * @method static list<string> names()
 * @method static string|null origin(string $name)
 * @method static ChartDriver get(string $name)
 * @method static string default()
 * @method static ChartDriverManager setDefault(string $name)
 *
 * @see ChartDriverManager
 */
final class ChartDrivers extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ChartDriverManager::class;
    }
}
