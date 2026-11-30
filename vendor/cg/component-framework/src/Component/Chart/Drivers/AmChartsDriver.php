<?php

namespace Cg\ComponentFramework\Component\Chart\Drivers;

/**
 * amCharts 5。專屬選項（driverOptions.amcharts）：
 *   raw           完整 JsonParser config（type=raw 時必填）
 *   merge         依 chart／xAxis／yAxis／yAxis2／cursor／legend／series.{key} 合併的原生 settings
 *   zoomOutButton 藍色還原縮放按鈕（預設顯示）
 *   xAxisTooltip  游標在水平軸上的值標籤（預設顯示）
 *   yAxisTooltip  游標在垂直軸上的值標籤（預設顯示）
 *   renderer      canvas（預設）或 svg
 * 全站預設在 config('cg-components.chart.driver_options.amcharts')，各自獨立開關。
 */
final class AmChartsDriver extends ManifestDriver
{
    protected function manifestPath(): string
    {
        return resource_path('js/chart/drivers/amcharts/driver.json');
    }

    public const RENDERERS = ['canvas', 'svg'];

    public function validate(array $spec): array
    {
        $renderer = $spec['driverOptions']['amcharts']['renderer'] ?? 'canvas';

        if (! in_array($renderer, self::RENDERERS, true)) {
            return ["amcharts 的 renderer 只接受 canvas 或 svg（收到 [{$renderer}]）。"];
        }

        if (($spec['type'] ?? null) === 'raw' && empty($spec['driverOptions']['amcharts']['raw'])) {
            return ['amcharts 的 raw 圖表需要 driverOptions.amcharts.raw（請用 rawConfig()）。'];
        }

        return [];
    }
}
