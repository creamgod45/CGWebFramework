<?php

namespace App\Component\Chart\Drivers;

/**
 * amCharts 5。專屬選項（driverOptions.amcharts）：
 *   raw           完整 JsonParser config（type=raw 時必填）
 *   merge         依 chart／xAxis／yAxis／yAxis2／cursor／legend／series.{key} 合併的原生 settings
 *   zoomOutButton 顯示內建的藍色還原縮放小按鈕（預設隱藏）
 */
final class AmChartsDriver extends ManifestDriver
{
    protected function manifestPath(): string
    {
        return resource_path('js/chart/drivers/amcharts/driver.json');
    }

    public function validate(array $spec): array
    {
        if (($spec['type'] ?? null) === 'raw' && empty($spec['driverOptions']['amcharts']['raw'])) {
            return ['amcharts 的 raw 圖表需要 driverOptions.amcharts.raw（請用 rawConfig()）。'];
        }

        return [];
    }
}
