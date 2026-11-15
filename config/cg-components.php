<?php

return [
    /*
     * Third-party or application components are registered explicitly. A file
     * appearing under app/Component never becomes public API by directory scan.
     *
     * 'money' => [
     *     'class' => App\Component\Money\Money::class,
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
     * 'drivers' => ['echarts' => App\Chart\EChartsDriver::class],
     */
    'chart' => [
        'driver' => env('CG_CHART_DRIVER', 'amcharts'),
        'drivers' => [],
    ],

    /* The integrated catalog is a developer surface and returns 404 when off. */
    'showcase' => [
        'enabled' => (bool) env('CG_COMPONENT_SHOWCASE', env('APP_DEBUG', false)),
    ],
];
