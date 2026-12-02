<?php

use App\Component\Table\Column;
use App\Component\Table\Filters\DateFilter;
use App\Component\Table\Filters\Dates\RelativePeriod;
use App\Component\Table\Filters\DateTimeFilter;
use App\Component\Table\Table;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

const DATE_FILTER_EVENTS = [
    1 => '2026-11-10 08:00:00',
    2 => '2026-11-12 00:00:00',
    3 => '2026-11-30 23:59:00',
    4 => '2026-12-01 12:00:00',
    5 => '2026-12-02 09:45:00',
    6 => '2026-12-12 18:00:00',
    7 => '2026-12-20 10:00:00',
];

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-02 10:30:00');
    CarbonImmutable::setTestNow('2026-12-02 10:30:00');

    Schema::create('table_events', function (Blueprint $table): void {
        $table->id();
        $table->date('happened_on');
        $table->dateTime('happened_at');
    });

    foreach (DATE_FILTER_EVENTS as $id => $moment) {
        DB::table('table_events')->insert(['id' => $id, 'happened_on' => substr($moment, 0, 10), 'happened_at' => $moment]);
    }
});

afterEach(function (): void {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

/** @param  array<int, mixed>  $filters */
function eventsTable(array $filters, string $query = ''): Table
{
    return Table::make([Column::make('happened_at')])
        ->query(DB::table('table_events')->orderBy('id'))
        ->filters($filters)
        ->request(Request::create('/events'.($query === '' ? '' : '?'.$query)));
}

/** @return list<int> */
function eventIds(Table $table): array
{
    return array_map(static fn (object $row): int => (int) $row->id, $table->resolve()->records());
}

function filterQuery(string $name, mixed $value): string
{
    return http_build_query(['filters' => ['_' => '1', $name => $value]]);
}

it('parses relative period syntax with case sensitive units and full width input', function () {
    $now = CarbonImmutable::parse('2026-12-02 10:30:00');
    $bounds = fn (string $period): array => array_map(
        static fn (CarbonImmutable $moment): string => $moment->format('Y-m-d H:i:s'),
        RelativePeriod::parse($period)->bounds($now),
    );

    expect($bounds('-3d'))->toBe(['2026-11-29 10:30:00', '2026-12-02 10:30:00'])
        ->and($bounds('3d'))->toBe(['2026-11-29 10:30:00', '2026-12-02 10:30:00'])
        ->and($bounds('+5h'))->toBe(['2026-12-02 10:30:00', '2026-12-02 15:30:00'])
        ->and($bounds('-1w'))->toBe(['2026-11-25 10:30:00', '2026-12-02 10:30:00'])
        ->and($bounds('-1y'))->toBe(['2025-12-02 10:30:00', '2026-12-02 10:30:00'])
        ->and($bounds('-30s'))->toBe(['2026-12-02 10:29:30', '2026-12-02 10:30:00'])
        ->and($bounds('-1S'))->toBe(['2026-09-02 10:30:00', '2026-12-02 10:30:00'])
        ->and($bounds('-15m'))->toBe(['2026-12-02 10:15:00', '2026-12-02 10:30:00'])
        ->and($bounds('-1M'))->toBe(['2026-11-02 10:30:00', '2026-12-02 10:30:00'])
        ->and($bounds('－１Ｍ'))->toBe(['2026-11-02 10:30:00', '2026-12-02 10:30:00'])
        ->and($bounds('-1M2w'))->toBe(['2026-10-19 10:30:00', '2026-12-02 10:30:00'])
        ->and(RelativePeriod::parse('-1M2w')->describe())->toBe('過去 1 個月 2 週')
        ->and(RelativePeriod::parse('+5h')->describe())->toBe('未來 5 小時')
        ->and(RelativePeriod::parse('-1S')->describe())->toBe('過去 1 季');

    foreach (['', 'abc', '3x', '0d', '-d', '2026-11-12', '1d; DROP TABLE', str_repeat('1d', 40)] as $invalid) {
        expect(RelativePeriod::parse($invalid))->toBeNull();
    }
});

it('filters dates between from and to inclusively on date and datetime columns', function () {
    $query = filterQuery('on', ['from' => '2026-11-12', 'to' => '2026-12-01']);

    expect(eventIds(eventsTable([DateFilter::make('on')->field('happened_on')], $query)))->toBe([2, 3, 4])
        ->and(eventIds(eventsTable([DateFilter::make('on')->field('happened_at')], $query)))->toBe([2, 3, 4])
        ->and(eventIds(eventsTable([DateFilter::make('on')->field('happened_at')], filterQuery('on', ['from' => '2026-12-12']))))->toBe([6, 7])
        ->and(eventIds(eventsTable([DateFilter::make('on')->field('happened_at')], filterQuery('on', ['to' => '2026-11-12']))))->toBe([1, 2])
        ->and(eventIds(eventsTable([DateFilter::make('on')->field('happened_at')], filterQuery('on', '2026/11/12~2026/11/30'))))->toBe([2, 3]);
});

it('filters a single day when between is off', function () {
    $table = eventsTable([DateFilter::make('on', '日期')->field('happened_at')->between(false)], filterQuery('on', '2026-12-01'));
    $html = $table->toHtml();

    expect(eventIds($table))->toBe([4])
        ->and($html)->toContain('name="filters[on]"')->toContain('value="2026-12-01"')
        ->and($html)->not->toContain('filters[on][to]')
        ->and($html)->toContain('日期：2026-12-01');
});

it('filters datetimes to the minute and includes the whole end minute', function () {
    $filter = fn () => DateTimeFilter::make('at')->field('happened_at');

    expect(eventIds(eventsTable([$filter()], filterQuery('at', ['from' => '2026-11-30T23:59', 'to' => '2026-12-02T09:45']))))->toBe([3, 4, 5])
        ->and(eventIds(eventsTable([$filter()], filterQuery('at', ['from' => '2026-12-01T12:01', 'to' => '2026-12-02T09:44']))))->toBe([])
        // 只寫日期代表整天。
        ->and(eventIds(eventsTable([$filter()], filterQuery('at', ['from' => '2026-12-01', 'to' => '2026-12-02']))))->toBe([4, 5])
        ->and(eventIds(eventsTable([$filter()->withSeconds()], filterQuery('at', ['from' => '2026-12-02 09:45:00', 'to' => '2026-12-02 09:45:00']))))->toBe([5]);

    $html = eventsTable([$filter()], filterQuery('at', ['from' => '2026-11-30 23:59']))->toHtml();

    expect($html)->toContain('type="datetime-local"')->toContain('value="2026-11-30T23:59"');
});

it('accepts relative periods from the query string and presets', function () {
    $date = fn () => DateFilter::make('on')->field('happened_at');
    $time = fn () => DateTimeFilter::make('at')->field('happened_at');

    expect(eventIds(eventsTable([$date()], filterQuery('on', '-1d'))))->toBe([4, 5])
        ->and(eventIds(eventsTable([$time()], filterQuery('at', '-1d'))))->toBe([4, 5])
        ->and(eventIds(eventsTable([$time()], filterQuery('at', '-1h'))))->toBe([5])
        ->and(eventIds(eventsTable([$date()], filterQuery('on', '+1M'))))->toBe([5, 6, 7])
        ->and(eventIds(eventsTable([$time()], filterQuery('at', '+5h'))))->toBe([]);

    $table = eventsTable(
        [$date()->label('日期')->presets(['-7d' => '最近 7 天', '+1M' => '未來一個月'])],
        filterQuery('on', ['period' => '-7d', 'from' => '2020-01-01']),
    );
    $html = $table->toHtml();

    expect(eventIds($table))->toBe([3, 4, 5])
        ->and($html)->toMatch('/<option value="-7d"\s+selected\s*>最近 7 天<\/option>/')
        ->and($html)->toContain('日期：最近 7 天');
});

it('rejects from later than to unless order validation is turned off', function () {
    $query = filterQuery('on', ['from' => '2026-12-01', 'to' => '2026-11-12']);
    $table = eventsTable([DateFilter::make('on', '日期')->field('happened_at')], $query);
    $result = $table->resolve();
    $html = $table->toHtml();

    expect(eventIds($table))->toBe([1, 2, 3, 4, 5, 6, 7])
        ->and($result->filterValues['on'])->toBeNull()
        ->and($result->filterErrors['on'])->toBe(['起始日期不能晚於結束日期。'])
        ->and($html)->toContain('起始日期不能晚於結束日期。')
        ->and($html)->toContain('aria-invalid="true"')
        ->and($html)->toMatch('/<details[^>]*cg-table-filters[^>]*open/')
        // 原樣回填使用者輸入。
        ->and($html)->toContain('value="2026-12-01"')->toContain('value="2026-11-12"');

    $swapped = eventsTable([DateFilter::make('on')->field('happened_at')->validateOrder(false)], $query);

    expect(eventIds($swapped))->toBe([2, 3, 4])
        ->and($swapped->resolve()->filterErrors)->toBe([]);
});

it('limits selectable dates to the configured range', function () {
    $filter = fn () => DateFilter::make('on')->field('happened_at')->range('2026-11-12', '2026-12-12');

    $outside = eventsTable([$filter()], filterQuery('on', ['from' => '2026-11-01', 'to' => '2026-11-30']));
    $html = $outside->toHtml();

    expect($outside->resolve()->filterErrors['on'])->toBe(['只能選擇 2026-11-12 ～ 2026-12-12 之間的日期。'])
        ->and($html)->toContain('min="2026-11-12"')->toContain('max="2026-12-12"')
        ->and($html)->toContain('可選範圍：2026-11-12 ～ 2026-12-12')
        ->and(eventIds(eventsTable([$filter()], filterQuery('on', ['from' => '2026-11-12', 'to' => '2026-12-12']))))->toBe([2, 3, 4, 5, 6])
        // 只填一端時，另一端收進可選範圍，不會查到範圍外的資料。
        ->and(eventIds(eventsTable([$filter()], filterQuery('on', ['from' => '2026-12-10']))))->toBe([6])
        ->and(eventIds(eventsTable([$filter()], filterQuery('on', ['to' => '2026-11-12']))))->toBe([2])
        ->and(eventsTable([$filter()], filterQuery('on', '-1M'))->resolve()->filterErrors)->toHaveKey('on')
        ->and(eventIds(eventsTable([$filter()], filterQuery('on', '-7d'))))->toBe([3, 4, 5]);
});

it('supports range strings, relative ranges, carbon and multiple windows', function () {
    $multi = fn () => DateFilter::make('on')->field('happened_at')->range([['2026-11-01', '2026-11-12'], '2026-12-10~2026-12-31']);

    expect(eventIds(eventsTable([$multi()], filterQuery('on', ['from' => '2026-12-12', 'to' => '2026-12-31']))))->toBe([6, 7])
        // 跨過兩段範圍中間的空檔不允許。
        ->and(eventsTable([$multi()], filterQuery('on', ['from' => '2026-11-10', 'to' => '2026-12-12']))->resolve()->filterErrors['on'])
        ->toBe(['只能選擇 2026-11-01 ～ 2026-11-12、2026-12-10 ～ 2026-12-31 之間的日期。'])
        ->and(eventsTable([$multi()], '')->toHtml())->toContain('min="2026-11-01"')->toContain('max="2026-12-31"');

    $relative = DateTimeFilter::make('at')->field('happened_at')->range('-7d');
    $carbon = DateFilter::make('on')->field('happened_at')->range(CarbonImmutable::parse('2026-12-01'), null);
    $period = DateFilter::make('on')->field('happened_at')->range(CarbonPeriod::create('2026-11-30', '2026-12-02'));

    expect(eventsTable([$relative], filterQuery('at', ['from' => '2026-11-20T00:00']))->resolve()->filterErrors['at'])
        ->toBe(['只能選擇 2026-11-25 10:30 ～ 2026-12-02 10:30 之間的時間。'])
        ->and(eventIds(eventsTable([$relative], filterQuery('at', ['from' => '2026-12-01T00:00']))))->toBe([4, 5])
        ->and(eventIds(eventsTable([$carbon], filterQuery('on', ['from' => '2026-12-12']))))->toBe([6, 7])
        ->and(eventsTable([$carbon], '')->toHtml())->toContain('可選範圍：2026-12-01 之後')
        ->and(eventIds(eventsTable([$period], filterQuery('on', ['to' => '2026-12-02']))))->toBe([3, 4, 5]);
});

it('reports invalid dates and malformed input without applying the filter', function (mixed $value, string $message) {
    $result = eventsTable([DateFilter::make('on')->field('happened_at')->multiple(2)], filterQuery('on', $value))->resolve();

    expect($result->filterErrors['on'][0] ?? null)->toBe($message)
        ->and($result->filterValues['on'])->toBeNull()
        ->and(count($result->records()))->toBe(7);
})->with([
    'overflow day' => [['from' => '2026-02-31'], '「2026-02-31」不是有效的日期。'],
    'natural language' => [['from' => 'next monday'], '「next monday」不是有效的日期。'],
    'sql in a date' => [['from' => "2026-11-12' OR 1=1 --"], "「2026-11-12' OR 1=1 --」不是有效的日期。"],
    'hour out of range' => [['from' => '2026-11-12 25:00'], '「2026-11-12 25:00」不是有效的日期。'],
    'unknown key' => [['since' => '2026-11-12'], '篩選值的格式不正確。'],
    'nested array bound' => [['from' => ['2026-11-12']], '篩選值的格式不正確。'],
    'too many segments' => [['2026-11-12', '2026-11-13', '2026-11-14'], '最多只能輸入 2 段時間。'],
    'unknown period' => [['period' => '-3x'], '無法辨識的時間週期「-3x」。'],
]);

it('only accepts one segment unless multiple is enabled', function () {
    $query = filterQuery('on', ['2026-11-12', '2026-12-01']);

    expect(eventsTable([DateFilter::make('on')->field('happened_at')], $query)->resolve()->filterErrors['on'])->toBe(['只能輸入一段時間。'])
        ->and(eventIds(eventsTable([DateFilter::make('on')->field('happened_at')->multiple()], $query)))->toBe([2, 4]);
});

it('combines multiple segments with or and renders a blank row for the next one', function () {
    $table = eventsTable([DateFilter::make('on', '日期')->field('happened_at')->multiple(3)], filterQuery('on', [
        ['from' => '2026-11-10', 'to' => '2026-11-12'],
        ['period' => '-1d'],
    ]));
    $html = $table->toHtml();

    expect(eventIds($table))->toBe([1, 2, 4, 5])
        ->and($html)->toContain('name="filters[on][0][from]"')->toContain('name="filters[on][1][period]"')
        ->and($html)->toContain('name="filters[on][2][from]"')->not->toContain('filters[on][3]')
        ->and($html)->toContain('日期：2026-11-10 ～ 2026-11-12、過去 1 天');
});

it('accepts carbon, strings, periods and lists as defaults and validates declarations', function () {
    $carbon = DateFilter::make('on')->field('happened_at')->default(CarbonImmutable::parse('2026-12-01'), Carbon::parse('2026-12-02 08:00'));
    $string = DateTimeFilter::make('at')->field('happened_at')->default('2026-12-01 12:00~2026-12-02 09:45');
    $period = DateFilter::make('on')->field('happened_at')->default('-1d');
    $list = DateFilter::make('on')->field('happened_at')->multiple()->default([['2026-11-10', '2026-11-10'], '2026-12-20']);

    expect(eventIds(eventsTable([$carbon])))->toBe([4, 5])
        ->and(eventIds(eventsTable([$string])))->toBe([4, 5])
        ->and(eventIds(eventsTable([$period])))->toBe([4, 5])
        ->and(eventIds(eventsTable([$list])))->toBe([1, 7])
        ->and(eventsTable([$carbon])->toHtml())->toContain('value="2026-12-01"')->toContain('value="2026-12-02"')
        // 使用者送出過篩選表單（只有哨兵）後不再套用預設值。
        ->and(eventIds(eventsTable([$period], 'filters[_]=1')))->toBe([1, 2, 3, 4, 5, 6, 7]);

    expect(fn () => DateFilter::make('on')->default('2026-13-01'))->toThrow(InvalidArgumentException::class, '不是有效的日期')
        ->and(fn () => DateFilter::make('on')->range('later'))->toThrow(InvalidArgumentException::class, 'range()')
        ->and(fn () => DateFilter::make('on')->presets(['week' => '一週']))->toThrow(InvalidArgumentException::class, 'preset')
        ->and(fn () => DateFilter::make('on')->multiple(0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => eventsTable([DateFilter::make('on')->field('happened_at')->range('2026-12-12', '2026-11-12')])->resolve())
        ->toThrow(InvalidArgumentException::class, '起始日期不能晚於結束日期');
});

it('filters in-memory records holding carbon instances or strings', function () {
    $records = collect(DATE_FILTER_EVENTS)->map(fn (string $moment, int $id): array => [
        'id' => $id,
        'at' => $id % 2 === 0 ? CarbonImmutable::parse($moment) : $moment,
    ])->values()->all();

    $table = Table::make([Column::make('id')])->records($records)
        ->filters([DateTimeFilter::make('at')->range('2026-11-01', '2026-12-31')])
        ->request(Request::create('/events?'.filterQuery('at', ['from' => '2026-11-30T23:59', 'to' => '2026-12-02T09:45'])));

    expect(array_column($table->resolve()->records(), 'id'))->toBe([3, 4, 5]);
});

it('disables presets that fall outside the selectable range today', function () {
    $filter = fn () => DateFilter::make('on')->field('happened_at')
        ->range('2026-11-12', '2026-12-12')
        ->presets(['-7d' => '最近 7 天', '-1M' => '最近一個月', '+1M' => '未來一個月']);

    $html = eventsTable([$filter()])->toHtml();

    expect($html)->toMatch('/<option value="-7d"\s*>最近 7 天<\/option>/')
        ->and($html)->toMatch('/<option value="-1M"\s+disabled>最近一個月（超出可選範圍）<\/option>/')
        ->and($html)->toMatch('/<option value="\+1M"\s+disabled>未來一個月（超出可選範圍）<\/option>/');

    // 網址已經選了超出範圍的週期：保持選取（不停用），讓錯誤訊息和選單對得上。
    $selected = eventsTable([$filter()], filterQuery('on', ['period' => '-1M']));

    expect($selected->resolve()->filterErrors['on'])->toBe(['只能選擇 2026-11-12 ～ 2026-12-12 之間的日期。'])
        ->and($selected->toHtml())->toMatch('/<option value="-1M"\s+selected\s*>最近一個月（超出可選範圍）<\/option>/');
});
