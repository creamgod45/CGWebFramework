<?php

return [
    /*
     * Third-party or application components are registered explicitly. A file
     * appearing under app/Component never becomes public API by directory scan.
     *
     * 'money' => [
     *     'class' => Cg\ComponentFramework\Component\Money\Money::class,
     *     'label' => 'Money',
     *     'category' => 'content',
     *     'description' => 'Formats a monetary amount.',
     *     'tags' => ['currency'],
     *     'package' => 'acme/money-component',
     *     'since' => '1.0.0',
     * ],
     */
    'extensions' => [],

    /*
     * Chart drivers. 'driver' is the default for every Chart that does not call
     * ->driver(); 'drivers' registers extra ChartDriver classes by name
     * (the matching frontend driver is registered with registerChartDriver()).
     *
     * 'drivers' => ['echarts' => Cg\ComponentFramework\Chart\EChartsDriver::class],
     */
    'chart' => [
        'driver' => env('CG_CHART_DRIVER', 'amcharts'),
        'drivers' => [],

        /*
         * 各驅動的預設選項（每張圖可用 ->driverOptions() 或對應方法覆寫）。
         * amCharts 原生 UI 元件各自獨立開關，預設與 amCharts 相同＝顯示：
         *   zoomOutButton  藍色圓形還原縮放按鈕            ->zoomOutButton(false)
         *   xAxisTooltip   游標在水平軸上的值標籤          ->axisTooltips(x: false)
         *   yAxisTooltip   游標在垂直軸上的值標籤          ->axisTooltips(y: false)
         *   renderer       canvas（預設，適合大量資料／即時更新）或 svg
         *                  （向量、點擊判斷不受瀏覽器防指紋雜訊影響）  ->renderer('svg')
         */
        'driver_options' => [
            'amcharts' => [
                'zoomOutButton' => (bool) env('CG_CHART_AMCHARTS_ZOOM_OUT_BUTTON', true),
                'xAxisTooltip' => (bool) env('CG_CHART_AMCHARTS_X_AXIS_TOOLTIP', true),
                'yAxisTooltip' => (bool) env('CG_CHART_AMCHARTS_Y_AXIS_TOOLTIP', true),
                'renderer' => env('CG_CHART_AMCHARTS_RENDERER', 'svg'),
            ],
        ],
    ],

    /* The integrated catalog is a developer surface and returns 404 when off. */
    'showcase' => [
        'enabled' => (bool) env('CG_COMPONENT_SHOWCASE', env('APP_DEBUG', false)),
    ],
];
