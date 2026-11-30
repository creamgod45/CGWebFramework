<?php

namespace Cg\ComponentFramework\Component\Chart\Testing;

use Cg\ComponentFramework\Component\Chart\Chart;
use Cg\ComponentFramework\Component\Chart\ChartCapabilities;
use Cg\ComponentFramework\Component\Chart\ChartDriverManager;
use Cg\ComponentFramework\Component\Chart\ChartSeries;
use Cg\ComponentFramework\Component\Chart\Contracts\ChartDriver;
use Throwable;

/**
 * PHP 端驅動契約：任何 ChartDriver 都該通過。回傳違規清單，空陣列＝符合標準介面。
 *
 *   it("{$name} satisfies the driver contract", fn () =>
 *       expect(ChartDriverContract::violations($driver))->toBe([]));
 *
 * 前端對應：resources/js/chart/testing.js 的 runDriverContract()。
 */
final class ChartDriverContract
{
    /** @return list<string> */
    public static function violations(ChartDriver $driver): array
    {
        $violations = [];
        $name = $driver->name();
        $capabilities = $driver->capabilities();

        if (! preg_match('/^[a-z][a-z0-9-]*$/', $name)) {
            $violations[] = "name [{$name}] 必須是小寫字母、數字與連字號。";
        }

        if ($capabilities === []) {
            $violations[] = 'capabilities 不可為空。';
        }

        foreach (array_diff($capabilities, ChartCapabilities::KNOWN) as $unknown) {
            $violations[] = "未知的能力 [{$unknown}]。";
        }

        if (collect($capabilities)->doesntContain(fn (string $item): bool => str_starts_with($item, 'type:'))) {
            $violations[] = '至少要支援一種圖表類型（type:*）。';
        }

        if (count($capabilities) !== count(array_unique($capabilities))) {
            $violations[] = 'capabilities 有重複項目。';
        }

        $manager = app(ChartDriverManager::class);

        if (! $manager->has($name)) {
            $violations[] = "驅動 [{$name}] 沒有註冊到 ChartDriverManager。";

            return $violations;
        }

        foreach (array_filter($capabilities, fn (string $item): bool => str_starts_with($item, 'type:') && ! in_array($item, ['type:gantt', 'type:raw'], true)) as $capability) {
            $type = substr($capability, 5);

            try {
                $chart = Chart::make("contract-{$name}-{$type}")
                    ->driver($name)
                    ->type($type)
                    ->categoryField('m')
                    ->series([ChartSeries::make('v', 'Value')])
                    ->data([['m' => 'Jan', 'v' => 1]]);

                $html = $chart->toHtml();

                if (! str_contains($html, 'data-chart=')) {
                    $violations[] = "type [{$type}] 沒有輸出 data-chart。";
                }

                $problems = $driver->validate($chart->spec());

                if ($problems !== []) {
                    $violations[] = "type [{$type}] 的標準規格被 validate() 拒絕：".implode('；', $problems);
                }

                $missing = $chart->unsupported();

                if (array_intersect($missing, ["type:{$type}"]) !== []) {
                    $violations[] = "宣告支援 [{$type}] 卻在 unsupported() 回報缺少。";
                }
            } catch (Throwable $exception) {
                $violations[] = "type [{$type}] 無法渲染：{$exception->getMessage()}";
            }
        }

        return $violations;
    }
}
