<?php

namespace Cg\ComponentFramework\Component\Chart\Drivers;

/**
 * Chart.js。專屬選項（driverOptions.chartjs）：
 *   merge  深度合併進 Chart.js config 的原生設定（例如 ['options' => ['plugins' => […]]]）
 */
final class ChartJsDriver extends ManifestDriver
{
    protected function manifestPath(): string
    {
        return resource_path('js/chart/drivers/chartjs/driver.json');
    }
}
