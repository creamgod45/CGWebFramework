@php
    use App\Component\Chart\Chart;
    use App\Component\Chart\ChartSeries;

    $rows = collect(range(0, 179))->map(fn ($i) => [
        'date' => now()->startOfDay()->subDays(179 - $i)->toDateString(),
        'revenue' => round(1000 + 300 * sin($i / 9) + $i * 4 + (($i * 37) % 90), 2),
        'orders' => 40 + (($i * 13) % 25) + (int) ($i / 6),
        'margin' => round(0.22 + 0.06 * cos($i / 14), 3),
    ])->all();
@endphp
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chart demo</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-100 p-4 md:p-8">
<main class="mx-auto max-w-6xl space-y-6">
    <h1 class="text-2xl font-semibold">Chart 元件示範（amCharts 5）</h1>

    {{-- Y1／Y2、標籤避讓、多點游標、範圍/粒度、匯出、縮放同步 --}}
    {{ Chart::make('sales')
        ->line()
        ->dateField('date')
        ->time(['1M', '3M', '6M', 'all'], ['day', 'week', 'month'])
        ->series([
            ChartSeries::make('revenue', '營收')->color('#2563eb')->labels(angle: -40, style: 'badge', minGap: 44),
            ChartSeries::make('orders', '訂單數')->type('column')->color('#f59e0b')->y2(),
        ])
        ->axis(1, '營收 (NT$)', min: 0, format: '#,###')
        ->axis(2, '訂單數')
        ->cursor('multi')
        ->syncZoom('dash')
        ->scrollbar()
        ->exportable(['png', 'jpg', 'svg', 'pdf', 'csv', 'json', 'xlsx', 'print', 'html'], 'sales')
        ->font('Noto Sans TC', 'notosans-tc')
        ->data($rows)
        ->height('420px') }}

    {{-- 同一個 sync group：縮放會同步 --}}
    {{ Chart::make('margin')
        ->area()
        ->dateField('date')
        ->series([ChartSeries::make('margin', '毛利率')->smooth()->color('#16a34a')])
        ->axis(1, null, format: '0.0%')
        ->cursor('vertical')
        ->syncZoom('dash')
        ->data($rows)
        ->height('240px') }}

    <div class="grid gap-6 md:grid-cols-2">
        {{ Chart::make('share')
            ->donut()
            ->renderer('svg')
            ->categoryField('channel')
            ->series([ChartSeries::make('value', '佔比')])
            ->exportable(['png', 'csv'])
            ->data([['channel' => '官網', 'value' => 52], ['channel' => '門市', 'value' => 31], ['channel' => '批發', 'value' => 17]])
            ->height('320px') }}

        {{ Chart::make('bars')
            ->bar()
            ->categoryField('city')
            ->series([ChartSeries::make('sales', '銷量')->labels()])
            ->cursor('horizontal')
            ->theme('dark')
            ->style(['background' => '#0f172a', 'textColor' => '#e2e8f0'])
            ->data([['city' => '台北', 'sales' => 120], ['city' => '台中', 'sales' => 86], ['city' => '高雄', 'sales' => 64]])
            ->height('320px') }}
    </div>

    {{ Chart::gantt('plan')
        ->tasks([
            ['id' => 'design', 'name' => '設計', 'start' => now()->startOfWeek()->toDateString(), 'duration' => 4, 'progress' => 100, 'link' => ['dev']],
            ['id' => 'dev', 'name' => '開發', 'start' => now()->startOfWeek()->addDays(4)->toDateString(), 'duration' => 8, 'progress' => 40, 'link' => ['qa']],
            ['id' => 'qa', 'name' => '測試', 'start' => now()->startOfWeek()->addDays(14)->toDateString(), 'duration' => 3, 'progress' => 0],
        ])
        ->height('360px') }}

    {{-- 原生 amCharts JSON config：不用重新學習 --}}
    {{ Chart::make('native')
        ->rawConfig([
            'type' => 'XYChart',
            'settings' => ['layout' => 'vertical'],
            'properties' => ['xAxes' => ['#axis-0'], 'yAxes' => ['#axis-1'], 'series' => ['#series-0']],
            'refs' => [
                ['data' => []],
                ['axis-0' => ['type' => 'CategoryAxis', 'settings' => ['categoryField' => 'city', 'renderer' => ['type' => 'AxisRendererX']], 'properties' => ['data' => '#data']]],
                ['axis-1' => ['type' => 'ValueAxis', 'settings' => ['renderer' => ['type' => 'AxisRendererY']]]],
                ['series-0' => ['type' => 'ColumnSeries', 'settings' => ['xAxis' => '#axis-0', 'yAxis' => '#axis-1', 'categoryXField' => 'city', 'valueYField' => 'sales'], 'properties' => ['data' => '#data']]],
            ],
        ])
        ->exportable(['png'])
        ->data([['city' => '台北', 'sales' => 120], ['city' => '台中', 'sales' => 86], ['city' => '高雄', 'sales' => 64]])
        ->height('280px') }}

    {{-- 沒資料：預設顯示「無資料」，也可自訂文字 --}}
    <div class="grid gap-6 md:grid-cols-2">
        {{ Chart::make('empty-default')->title('預設無資料')->column()->categoryField('m')->series(['v' => '訂單'])->height('220px') }}
        {{ Chart::make('empty-cursor-on')->title('無資料仍顯示游標')->column()->categoryField('m')->series(['v' => '訂單'])->cursorWhenEmpty()->height('220px') }}
        {{ Chart::make('empty-custom')->title('自訂無資料')->donut()->categoryField('m')->series(['v' => '訂單'])->data([])->emptyText('本月沒有訂單', '換個日期範圍試試')->height('220px') }}
    </div>

    {{-- 參考線／區間／時間標記：不用寫 amCharts JSON --}}
    {{ Chart::make('marks')
        ->title('標記範例', '目標線、正常區間、事件日期、活動期間')
        ->line()->dateField('date')
        ->series(['revenue' => '營收'])
        ->data($rows)
        ->numberFormat('#,###')
        ->markBand(1000, 1400, '正常範圍', '#16a34a')
        ->markLine(1600, '目標', '#dc2626')
        ->markDate(now()->subDays(100), '改版', '#7c3aed')
        ->markPeriod(now()->subDays(60), now()->subDays(45), '促銷', '#f59e0b')
        ->height('360px') }}

    {{-- 換驅動：同一份規格用 Chart.js 畫；驅動沒有的能力（Y2、同步、匯出 pdf）會降級而不是壞掉 --}}
    <div class="grid gap-6 md:grid-cols-2">
        {{ Chart::make('driver-chartjs')
            ->driver('chartjs')->title('Chart.js 驅動', '同一份規格')
            ->line()->dateField('date')
            ->series(['revenue' => '營收'])
            ->data($rows)->numberFormat('#,###')
            ->exportable(['png', 'csv'], 'chartjs-demo')
            ->height('320px') }}
        {{ Chart::make('driver-chartjs-degrade')
            ->driver('chartjs')->title('降級示範', 'Y2／pdf／scrollbar 不支援')
            ->column()->categoryField('m')
            ->series([ChartSeries::make('v', '訂單'), ChartSeries::make('w', '退貨')->y2()->type('line')])
            ->data([['m' => '1月', 'v' => 12, 'w' => 2], ['m' => '2月', 'v' => 18, 'w' => 4], ['m' => '3月', 'v' => 9, 'w' => 1]])
            ->exportable(['png', 'pdf'])->scrollbar()
            ->height('320px') }}
    </div>
</main>
</body>
</html>
