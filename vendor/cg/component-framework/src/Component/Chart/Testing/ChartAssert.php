<?php

namespace Cg\ComponentFramework\Component\Chart\Testing;

use Cg\ComponentFramework\Component\Chart\Chart;
use Cg\ComponentFramework\Component\Chart\ChartCapabilities;
use Cg\ComponentFramework\Component\Chart\ChartDriverManager;
use InvalidArgumentException;
use PHPUnit\Framework\Assert;

/**
 * 對 Chart 規格做鏈式斷言，失敗訊息直接說明哪裡不符。
 *
 *   ChartAssert::for($chart)
 *       ->driver('chartjs')->type('column')->hasSeries('revenue', axis: 2)
 *       ->hasRows(12)->supportedByDriver()
 *       ->driverOption('chartjs', 'merge.options.plugins', ['legend' => ['display' => false]]);
 *
 * 也接受已渲染的 HTML（從 data-chart 還原規格），所以頁面／元件測試可以直接驗輸出。
 */
final class ChartAssert
{
    /** @param  array<string, mixed>  $spec */
    private function __construct(private readonly array $spec, private readonly ?Chart $chart, private readonly ?string $html) {}

    public static function for(Chart|string $subject): self
    {
        if ($subject instanceof Chart) {
            return new self($subject->spec(), $subject, null);
        }

        if (! preg_match('/data-chart="([^"]+)"/', $subject, $matches)) {
            throw new InvalidArgumentException('ChartAssert：HTML 裡找不到 data-chart 屬性。');
        }

        return new self(json_decode(html_entity_decode($matches[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR), null, $subject);
    }

    /** @return array<string, mixed> */
    public function spec(): array
    {
        return $this->spec;
    }

    public function driver(string $name): self
    {
        Assert::assertSame($name, $this->spec['driver'] ?? null, "Chart driver 應為 [{$name}]。");

        return $this;
    }

    public function type(string $type): self
    {
        Assert::assertSame($type, $this->spec['type'] ?? null, "Chart type 應為 [{$type}]。");

        return $this;
    }

    public function cursor(string $cursor): self
    {
        Assert::assertSame($cursor, $this->spec['cursor'] ?? null);

        return $this;
    }

    public function syncGroup(?string $group): self
    {
        Assert::assertSame($group, $this->spec['sync'] ?? null);

        return $this;
    }

    public function hasSeries(string $key, ?int $axis = null, ?string $type = null): self
    {
        $found = collect($this->spec['series'] ?? [])->firstWhere('key', $key);

        Assert::assertNotNull($found, "沒有序列 [{$key}]（實際：".implode('、', array_column($this->spec['series'] ?? [], 'key')).'）。');

        if ($axis !== null) {
            Assert::assertSame($axis, $found['axis'] ?? 1, "序列 [{$key}] 應在 Y{$axis} 軸。");
        }

        if ($type !== null) {
            Assert::assertSame($type, $found['type'] ?? $this->spec['type'] ?? null, "序列 [{$key}] 型別不符。");
        }

        return $this;
    }

    public function seriesCount(int $count): self
    {
        Assert::assertCount($count, $this->spec['series'] ?? []);

        return $this;
    }

    /** @param  list<string>  $formats */
    public function exports(array $formats): self
    {
        Assert::assertEqualsCanonicalizing($formats, $this->spec['export']['formats'] ?? []);

        return $this;
    }

    public function hasRows(int $count): self
    {
        Assert::assertNotNull($this->chart, 'hasRows() 需要傳入 Chart 實例（HTML 不帶資料列）。');
        Assert::assertCount($count, $this->chart->resolvedRows());

        return $this;
    }

    /** driverOptions.{driver} 的巢狀值（點記號）；不給 expected 只檢查存在。 */
    public function driverOption(string $driver, string $path, mixed $expected = null): self
    {
        $value = data_get($this->spec['driverOptions'][$driver] ?? [], $path, '__missing__');

        Assert::assertNotSame('__missing__', $value, "driverOptions.{$driver}.{$path} 不存在。");

        if (func_num_args() === 3) {
            Assert::assertEquals($expected, $value, "driverOptions.{$driver}.{$path} 不符。");
        }

        return $this;
    }

    public function lacksDriverOption(string $driver, string $path): self
    {
        Assert::assertSame('__missing__', data_get($this->spec['driverOptions'][$driver] ?? [], $path, '__missing__'), "driverOptions.{$driver}.{$path} 不該存在。");

        return $this;
    }

    /** 規格需要的能力（不論驅動是否支援）。 */
    public function requires(string ...$capabilities): self
    {
        $need = ChartCapabilities::required($this->spec, $this->spec['driver'] ?? '');

        foreach ($capabilities as $capability) {
            Assert::assertContains($capability, $need, "規格不需要 [{$capability}]（實際：".implode('、', $need).'）。');
        }

        return $this;
    }

    /** 目前驅動完整支援這張圖（不需降級）。 */
    public function supportedByDriver(): self
    {
        Assert::assertSame([], $this->missing(), 'Chart driver 不支援：'.implode('、', $this->missing()));

        return $this;
    }

    /** 目前驅動「缺」這些能力（用來驗證降級行為是預期內的）。 */
    public function unsupportedByDriver(string ...$capabilities): self
    {
        Assert::assertEqualsCanonicalizing($capabilities, $this->missing());

        return $this;
    }

    public function renders(string ...$needles): self
    {
        $html = $this->html ?? $this->chart?->toHtml() ?? '';

        foreach ($needles as $needle) {
            Assert::assertStringContainsString($needle, $html);
        }

        return $this;
    }

    /** @return list<string> */
    private function missing(): array
    {
        $driver = app(ChartDriverManager::class)->get($this->spec['driver'] ?? '');

        return ChartCapabilities::missing($this->spec, $driver->capabilities(), $driver->name());
    }
}
