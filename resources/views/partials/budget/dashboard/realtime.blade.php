@php
    use App\Component\Chart\Chart;
    use App\Component\Chart\ChartSeries;
    use Illuminate\Support\Carbon;
    use Random\Engine\Mt19937;
    use Random\Randomizer;

    // 模擬資料：近兩年（含本月共 24 個月）的每月預算與實際支出。
    // 固定種子的區域亂數產生器：重新整理數字不會跳動，也不會像 mt_srand() 那樣改到全域亂數狀態。
    // 接上真實資料時把 $budgetRows 換成查詢結果即可。
    $random = new Randomizer(new Mt19937(20241201));
    $budgetRows = [];
    $start = Carbon::now()->startOfMonth()->subMonths(23);

    for ($i = 0; $i < 24; $i++) {
        $month = $start->copy()->addMonths($i);
        // 年度預算逐年成長 8%，年底（11、12 月）與年中（6、7 月）是支出旺季
        $budget = (int) round((180000 + ($month->year - $start->year) * 14400) * (in_array($month->month, [6, 7, 11, 12], true) ? 1.25 : 1.0), -3);
        $actual = (int) round($budget * $random->getInt(78, 112) / 100, -2);

        $budgetRows[] = [
            'month' => $month->toDateString(),
            'budget' => $budget,
            'actual' => $actual,
            'variance' => $budget - $actual,
            'rate' => round($actual / $budget, 4),
        ];
    }

    $totalBudget = array_sum(array_column($budgetRows, 'budget'));
    $totalActual = array_sum(array_column($budgetRows, 'actual'));
    $overMonths = count(array_filter($budgetRows, fn (array $row): bool => $row['actual'] > $row['budget']));
    $current = end($budgetRows);

    $kpis = [
        ['label' => '兩年總預算', 'value' => 'NT$ '.number_format($totalBudget)],
        ['label' => '兩年實際支出', 'value' => 'NT$ '.number_format($totalActual)],
        ['label' => '整體執行率', 'value' => number_format($totalActual / $totalBudget * 100, 1).'%'],
        ['label' => '超支月份', 'value' => $overMonths.' / 24'],
        ['label' => '本月執行率', 'value' => number_format($current['rate'] * 100, 1).'%'],
    ];
@endphp
<div class="budget-realtime grid gap-4">
    <dl class="grid grid-cols-2 gap-3 md:grid-cols-5">
        @foreach ($kpis as $kpi)
            <div class="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                <dt class="text-xs text-slate-500">{{ $kpi['label'] }}</dt>
                <dd class="mt-1 text-lg font-semibold tabular-nums">{{ $kpi['value'] }}</dd>
            </div>
        @endforeach
    </dl>

    {{ Chart::make('budget-realtime')
        ->title('每月預算執行', '近兩年每月預算、實際支出與執行率')
        ->dateField('month', 'month')
        ->time(['6M', '1Y', 'all'])
        ->series([
            ChartSeries::make('budget', '預算')->type('column')->color('#94a3b8'),
            ChartSeries::make('actual', '實際支出')->type('column')->color('#2563eb'),
            ChartSeries::make('rate', '執行率')->type('line')->y2()->smooth()->color('#dc2626'),
        ])
        ->axis(1, '金額 (NT$)', min: 0, format: '#,###')
        ->axis(2, '執行率', min: 0, format: '0%')
        ->markLine(1, '上限', '#dc2626', axis: 2)
        ->markBand(0.9, 1, '目標', '#16a34a', axis: 2)
        ->cursor('vertical')
        ->legendValues()
        ->axisTooltips()
        ->scrollbar()
        ->exportable(['png', 'svg', 'pdf', 'csv', 'xlsx', 'html', 'print'], 'budget-monthly')
        ->font('Noto Sans TC', 'notosans-tc')
        ->data($budgetRows)
        ->height('420px') }}
</div>
