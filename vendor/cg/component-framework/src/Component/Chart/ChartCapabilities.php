<?php

namespace Cg\ComponentFramework\Component\Chart;

/**
 * 能力詞彙與「規格需要哪些能力」的推導。
 *
 * resources/js/chart/driver.js 的 requiredCapabilities() 是同一套規則；
 * tests/Fixtures/chart-capabilities.json 由兩邊的測試共同驗證，改一邊忘了另一邊會直接失敗。
 */
final class ChartCapabilities
{
    public const XY_TYPES = ['line', 'area', 'step', 'column', 'bar', 'scatter'];

    /** @var list<string> */
    public const KNOWN = [
        'type:line', 'type:area', 'type:step', 'type:column', 'type:bar', 'type:scatter',
        'type:pie', 'type:donut', 'type:gantt', 'type:raw',
        'zoom', 'pan', 'sync', 'axes:y2', 'cursor', 'cursor:multi', 'scrollbar', 'date-axis', 'granularity',
        'marks', 'labels', 'stacked', 'legend', 'legend:values', 'theme', 'palette', 'native', 'hook',
        'export:png', 'export:jpg', 'export:svg', 'export:pdf', 'export:csv', 'export:json', 'export:xlsx', 'export:print', 'export:html',
    ];

    /**
     * @param  array<string, mixed>  $spec  Chart::spec() 的輸出
     * @return list<string> 排序後的能力名稱
     */
    public static function required(array $spec, string $driver = ''): array
    {
        $type = $spec['type'] ?? 'line';
        $need = ['type:'.$type];
        $xy = in_array($type, self::XY_TYPES, true);
        $series = $spec['series'] ?? [];
        $zoom = $spec['zoom'] ?? [];
        $zooms = ($zoom['x'] ?? false) || ($zoom['y'] ?? false);

        if ($xy) {
            if ($zooms) {
                $need[] = 'zoom';
            }

            if ($zooms && ($zoom['mode'] ?? null) === 'pan') {
                $need[] = 'pan';
            }

            if (collect($series)->contains(fn (array $item): bool => ($item['axis'] ?? 1) === 2)) {
                $need[] = 'axes:y2';
            }

            if (($spec['cursor'] ?? 'cross') !== 'none') {
                $need[] = 'cursor';
            }

            if (in_array($spec['cursor'] ?? null, ['multi', 'segment'], true)) {
                $need[] = 'cursor:multi';
            }

            if (! empty($spec['scrollbar'])) {
                $need[] = 'scrollbar';
            }

            if (! empty($spec['dateField'])) {
                $need[] = 'date-axis';
            }

            if (! empty($spec['time']['granularity'])) {
                $need[] = 'granularity';
            }

            if (! empty($spec['marks'])) {
                $need[] = 'marks';
            }

            if (collect($series)->contains(fn (array $item): bool => ! empty($item['stacked']))) {
                $need[] = 'stacked';
            }

            if (! empty($spec['legendValues']) && ($spec['legend'] ?? true) !== false) {
                $need[] = 'legend:values';
            }
        }

        if (! empty($spec['sync'])) {
            $need[] = 'sync';
        }

        if (collect($series)->contains(fn (array $item): bool => ! empty($item['labels']))) {
            $need[] = 'labels';
        }

        if (($spec['legend'] ?? true) !== false && ! in_array($type, ['gantt', 'raw'], true)) {
            $need[] = 'legend';
        }

        if (! empty($spec['palette'])) {
            $need[] = 'palette';
        }

        if (! empty($spec['hook'])) {
            $need[] = 'hook';
        }

        if ($type === 'raw' || ! empty($spec['driverOptions'][$driver]['merge'])) {
            $need[] = 'native';
        }

        foreach ($spec['export']['formats'] ?? [] as $format) {
            $need[] = 'export:'.$format;
        }

        $need = array_values(array_unique($need));
        sort($need, SORT_STRING);

        return $need;
    }

    /**
     * @param  list<string>  $provided
     * @return list<string> 規格需要、但驅動沒有的能力
     */
    public static function missing(array $spec, array $provided, string $driver = ''): array
    {
        return array_values(array_diff(self::required($spec, $driver), $provided));
    }
}
