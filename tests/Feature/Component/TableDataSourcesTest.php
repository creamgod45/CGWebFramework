<?php

use App\Component\Table\Column;
use App\Component\Table\Filters\Filter;
use App\Component\Table\Filters\SelectFilter;
use App\Component\Table\Filters\TernaryFilter;
use App\Component\Table\Table;
use App\Component\Table\TableState;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Tests\Fixtures\Table\TableCustomer;
use Tests\Fixtures\Table\TableOrder;
use Tests\Fixtures\Table\TableOrderStatus;

function tableRequest(string $uri): void
{
    app()->instance('request', Request::create($uri));
}

/** @return list<string> 依畫面順序列出 data-row-key */
function tableRowKeys(string $html): array
{
    preg_match_all('/data-row-key="([^"]+)"/', $html, $matches);

    return $matches[1];
}

function orderColumns(): array
{
    return [
        Column::make('number', '單號')->searchable()->sortable(),
        Column::make('customer.name', '客戶')->searchable()->sortable(),
        Column::make('status', '狀態')->badge(['paid' => 'success', 'pending' => 'warning']),
        Column::make('total', '金額')->numeric()->sortable(),
    ];
}

beforeEach(function (): void {
    Schema::create('table_customers', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('tier');
    });
    Schema::create('table_orders', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('customer_id');
        $table->string('number');
        $table->string('status');
        $table->boolean('is_paid');
        $table->unsignedInteger('total');
        $table->string('note')->nullable();
        $table->timestamp('shipped_at')->nullable();
    });

    $ada = TableCustomer::create(['name' => 'Ada', 'tier' => 'gold']);
    $bob = TableCustomer::create(['name' => 'Bob', 'tier' => 'silver']);
    $cyd = TableCustomer::create(['name' => 'Cyd', 'tier' => 'gold']);

    foreach ([
        [$ada, 'A-001', 'paid', true, 1200, '加急', '2026-11-01 10:00:00'],
        [$bob, 'B-002', 'pending', false, 300, null, null],
        [$cyd, 'C-003', 'paid', true, 4500, '<禮盒>', '2026-11-03 08:30:00'],
        [$ada, 'A-004', 'refunded', false, 800, null, null],
        [$bob, 'B-005', 'paid', true, 50, null, '2026-11-05 12:00:00'],
    ] as [$customer, $number, $status, $paid, $total, $note, $shipped]) {
        $customer->orders()->create([
            'number' => $number, 'status' => $status, 'is_paid' => $paid,
            'total' => $total, 'note' => $note, 'shipped_at' => $shipped,
        ]);
    }
});

it('searches eloquent columns and relations with whereHas and keeps model keys as row keys', function () {
    tableRequest('/orders?search=bob');

    $html = Table::make(orderColumns())->model(TableOrder::class)->toHtml();

    expect(tableRowKeys($html))->toBe(['2', '5'])
        ->and($html)
        ->toContain('value="bob"')
        ->toContain('data-component="badge"')
        ->toContain('已付款')      // enum label()
        ->toContain('重設');
});

it('sorts by eloquent relation through an aggregate subquery and cycles sort urls', function () {
    tableRequest('/orders?sort=customer.name&direction=desc');

    $html = Table::make(orderColumns())->query(TableOrder::query()->orderBy('id'))->toHtml();

    // Cyd → Bob(2, 5) → Ada(1, 4)；原查詢的 orderBy('id') 保留為次要排序。
    expect(tableRowKeys($html))->toBe(['3', '2', '5', '1', '4'])
        ->and($html)
        ->toContain('aria-sort="descending"')
        // desc 的下一步是清除排序。
        ->toContain('href="http://localhost/orders"')
        ->toContain('href="http://localhost/orders?sort=number&amp;direction=asc"');
});

it('eager loads relations used by dotted columns to avoid n+1 queries', function () {
    tableRequest('/orders');
    DB::enableQueryLog();

    Table::make(orderColumns())->query(TableOrder::query())->toHtml();

    expect(DB::getQueryLog())->toHaveCount(2);
});

it('applies select ternary and relation filters to eloquent queries with indicators', function () {
    tableRequest('/orders?filters[_]=1&filters[status][]=paid&filters[status][]=refunded&filters[tier]=gold&filters[shipped]=1');

    $html = Table::make(orderColumns())
        ->query(TableOrder::query())
        ->filters([
            SelectFilter::make('status', '狀態')->options(TableOrderStatus::class)->multiple(),
            SelectFilter::make('tier', '客戶等級')->field('customer.tier')->options(['gold' => '金卡', 'silver' => '銀卡']),
            TernaryFilter::make('shipped', '出貨')->field('shipped_at')->nullable(),
        ])
        ->toHtml();

    expect(tableRowKeys($html))->toBe(['1', '3'])
        ->and($html)
        ->toContain('狀態：已付款、已退款')
        ->toContain('客戶等級：金卡')
        ->toContain('出貨：是')
        ->toContain('class="cg-table-indicators"')
        ->toContain('<span class="cg-table-toolbar__count">3</span>')
        // 移除單一篩選時帶「_」哨兵，避免預設值又被套回去。
        ->toContain('filters%5B_%5D=1&amp;filters%5Bstatus%5D%5B0%5D=paid');
});

it('uses filter defaults until the filter form is submitted and ignores values outside options', function () {
    $table = fn () => Table::make(orderColumns())
        ->query(TableOrder::query())
        ->filters([
            SelectFilter::make('status')->options(['paid' => '已付款', 'pending' => '待付款'])->default('pending'),
            Filter::make('is_paid', '已付款'),
        ]);

    tableRequest('/orders');
    expect(tableRowKeys($table()->toHtml()))->toBe(['2']);

    tableRequest('/orders?filters[_]=1&filters[status]=refunded');
    expect(tableRowKeys($table()->toHtml()))->toBe(['1', '2', '3', '4', '5']);

    tableRequest('/orders?filters[_]=1&filters[is_paid]=1');
    expect(tableRowKeys($table()->toHtml()))->toBe(['1', '3', '5']);
});

it('paginates queries and keeps table state in pagination links', function () {
    tableRequest('/orders?search=0&sort=total&direction=desc&page=2&tab=x');

    $html = Table::make(orderColumns())->query(TableOrder::query())->paginate(2)->toHtml();

    expect(tableRowKeys($html))->toBe(['4', '2'])
        ->and($html)
        ->toContain('data-component="pagination"')
        ->toContain('tab=x')
        ->toContain('search=0')
        ->toContain('sort=total')
        ->toContain('page=3')
        // 其他頁面參數在表單中以 hidden input 保留，分頁參數則重置。
        ->toContain('<input type="hidden" name="tab" value="x">')
        ->not->toContain('<input type="hidden" name="page"');
});

it('accepts per page choices only from the declared options', function () {
    tableRequest('/orders?per_page=4');
    $allowed = Table::make(orderColumns())->query(TableOrder::query())->paginate(2, [2, 4])->toHtml();

    tableRequest('/orders?per_page=500');
    $rejected = Table::make(orderColumns())->query(TableOrder::query())->paginate(2, [2, 4])->toHtml();

    expect(tableRowKeys($allowed))->toHaveCount(4)
        ->and($allowed)->toContain('每頁 4 筆')
        ->and(tableRowKeys($rejected))->toHaveCount(2);
});

it('supports relations and query builders without mutating the caller query', function () {
    tableRequest('/orders?search=A-&sort=total&direction=asc');

    $ada = TableCustomer::where('name', 'Ada')->firstOrFail();
    $relationHtml = Table::make([Column::make('number')->searchable(), Column::make('total')->sortable()])
        ->query($ada->orders())
        ->toHtml();

    $builder = DB::table('table_orders')->where('total', '>', 100);
    $builderHtml = Table::make([
        Column::make('number')->searchable(),
        Column::make('total')->sortable(),
    ])->records($builder)->rowKey('id')->toHtml();

    expect(tableRowKeys($relationHtml))->toBe(['4', '1'])
        ->and(tableRowKeys($builderHtml))->toBe(['4', '1'])
        ->and($builder->toSql())->not->toContain('like')
        ->and($builder->orders)->toBeNull();
});

it('rejects sorting on columns that were not declared sortable', function () {
    tableRequest('/orders?sort=note&direction=desc');

    $html = Table::make([Column::make('number'), Column::make('note')])
        ->query(TableOrder::query())
        ->defaultSort('number', 'desc')
        ->toHtml();

    // note 未宣告 sortable，退回預設排序：單號字串降冪。
    expect(tableRowKeys($html))->toBe(['3', '5', '2', '4', '1']);
});

it('searches sorts filters and paginates arrays and collections in memory', function () {
    $records = collect([
        ['id' => 1, 'first' => 'Ada', 'last' => 'Lovelace', 'role' => 'admin', 'score' => 30, 'active' => true],
        ['id' => 2, 'first' => 'Alan', 'last' => 'Turing', 'role' => 'editor', 'score' => 10, 'active' => false],
        ['id' => 3, 'first' => 'Grace', 'last' => 'Hopper', 'role' => 'admin', 'score' => 20, 'active' => true],
        ['id' => 4, 'first' => 'Alonzo', 'last' => 'Church', 'role' => 'viewer', 'score' => 40, 'active' => true],
    ]);
    $columns = [
        Column::make('name', '姓名')->stateUsing(fn (array $r) => $r['first'].' '.$r['last'])->searchable()->sortable(),
        Column::make('score', '分數')->sortable(),
    ];
    $filters = [
        SelectFilter::make('role')->options(['admin' => '管理員', 'editor' => '編輯', 'viewer' => '檢視']),
        TernaryFilter::make('active', '啟用'),
        Filter::make('high', '高分')->filterRecordsUsing(fn (array $r) => $r['score'] >= 20),
    ];

    tableRequest('/users?search=al&sort=name&direction=desc');
    $searched = Table::make($columns)->records($records)->rowKey('id')->toHtml();

    tableRequest('/users?filters[_]=1&filters[active]=1&filters[high]=1&sort=score&direction=asc&page=2');
    $filtered = Table::make($columns)->records($records->all())->filters($filters)->rowKey('id')->paginate(2)->toHtml();

    expect(tableRowKeys($searched))->toBe(['4', '2'])   // Alonzo、Alan（stateUsing 也能搜尋與排序）
        ->and(tableRowKeys($filtered))->toBe(['4'])     // 20, 30 在第 1 頁
        ->and($filtered)->toContain('page=1');
});

it('renders pre-paginated records without re-querying and attaches pagination automatically', function () {
    tableRequest('/orders?search=nope');
    $paginator = new LengthAwarePaginator(
        [['id' => 11, 'name' => 'X'], ['id' => 12, 'name' => 'Y']],
        total: 6,
        perPage: 2,
        currentPage: 1,
        options: ['path' => '/orders'],
    );

    $html = Table::make([Column::make('name')->searchable()])->records($paginator)->rowKey('id')->toHtml();

    expect(tableRowKeys($html))->toBe(['11', '12'])
        ->and($html)->toContain('data-component="pagination"');
});

it('lets closures read the table state for custom data loading', function () {
    tableRequest('/orders?search=C-');

    $html = Table::make([Column::make('number')->searchable()])
        ->records(fn (Table $table) => TableOrder::where('number', 'like', $table->getState()->search.'%')->paginate(10))
        ->toHtml();

    expect(tableRowKeys($html))->toBe(['3']);
});

it('toggles columns through a get form with defaults and a submitted sentinel', function () {
    $table = fn () => Table::make([
        Column::make('number', '單號'),
        Column::make('total', '金額')->toggleable(),
        Column::make('note', '備註')->toggleable(hiddenByDefault: true),
    ])->query(TableOrder::query());

    tableRequest('/orders');
    $default = $table()->toHtml();

    tableRequest('/orders?columns[]=&columns[]=note');
    $custom = $table()->toHtml();

    tableRequest('/orders?columns[]=');
    $none = $table()->toHtml();

    expect($default)
        ->toMatch('/<th[^>]*data-column="total"/')
        ->not->toMatch('/<t[hd][^>]*data-column="note"/')
        ->toMatch('/name="columns\[\]" value="note"\s*>/')
        ->and($custom)->toMatch('/<th[^>]*data-column="note"/')->not->toMatch('/<t[hd][^>]*data-column="total"/')
        ->and($none)->not->toMatch('/<t[hd][^>]*data-column="(note|total)"/')->toMatch('/<th[^>]*data-column="number"/');
});

it('moves collapsible columns into expandable detail rows with a no-js anchor fallback', function () {
    tableRequest('/orders');

    $html = Table::make([
        Column::make('number', '單號'),
        Column::make('note', '備註')->collapsible()->placeholder('—'),
        Column::make('shipped_at', '出貨時間')->dateTime()->collapsible(),
    ])->query(TableOrder::query()->whereKey([1, 3]))
        ->detail(fn (TableOrder $order) => new HtmlString('<p data-custom>#'.e($order->number).'</p>'))
        ->striped()
        ->toHtml();

    expect($html)
        ->toContain('cg-table--grouped')
        ->toContain('<tbody class="cg-table__group">')
        ->toContain('data-table-detail-toggle')
        ->toMatch('/href="#(cg-table-[a-f0-9]+-detail-0)" role="button"\s+aria-expanded="false" aria-controls="\1"/')
        ->toContain('<dt>備註</dt>')
        ->toContain('&lt;禮盒&gt;')
        ->toContain('2026-11-03 08:30')
        ->toContain('<p data-custom>#C-003</p>')
        ->toContain('colspan="2"')
        ->not->toMatch('/<th[^>]*data-column="note"/');
});

it('namespaces query strings per table and preserves other tables state', function () {
    tableRequest('/dash?users[search]=kept&orders[search]=a-0&orders_page=1');

    $html = Table::make(orderColumns())
        ->query(TableOrder::query())
        ->queryStringIdentifier('orders')
        ->paginate(10)
        ->toHtml();

    expect(tableRowKeys($html))->toBe(['1', '4'])
        ->and($html)
        ->toContain('name="orders[search]"')
        ->toContain('<input type="hidden" name="users[search]" value="kept">')
        ->toContain('orders%5Bsort%5D=number')
        ->toContain('users%5Bsearch%5D=kept');
});

it('formats column states with built-in presets', function () {
    tableRequest('/x');

    $html = Table::make([
        Column::make('price')->money('USD', 2, 'en'),
        Column::make('qty')->numeric(1)->suffix(' 件'),
        Column::make('title')->limit(5),
        Column::make('when')->date('Y/m/d'),
        Column::make('ok')->boolean('通過', '未通過'),
        Column::make('level')->badge(fn ($state) => $state > 2 ? 'danger' : 'info')->description(fn (array $r) => 'L'.$r['level']),
    ])->records([
        ['price' => 1234.5, 'qty' => 1500, 'title' => 'Hello World', 'when' => '2026-12-02 10:00:00', 'ok' => false, 'level' => 3],
    ])->toHtml();

    expect($html)
        ->toContain('$1,234.50')
        ->toContain('1,500.0 件')
        ->toContain('Hello…')
        ->toContain('2026/12/02')
        ->toContain('cg-table-boolean--false')
        ->toContain('aria-label="未通過"')
        ->toContain('cg-badge--danger')
        ->toContain('<span class="cg-table__description">L3</span>');
});

it('explains mismatched callbacks between query and memory sources', function () {
    tableRequest('/x?search=a&filters[_]=1&filters[recent]=1');

    expect(fn () => Table::make([Column::make('name')])
        ->records([['name' => 'a']])
        ->filters([Filter::make('recent')->query(fn ($q) => $q->where('x', 1))])
        ->toHtml())
        ->toThrow(InvalidArgumentException::class, '記憶體資料源需要 field() 或 filterRecordsUsing()')
        ->and(fn () => Table::make([Column::make('name')->searchUsing(fn ($q, $s) => $q)])
            ->records([['name' => 'a']])
            ->toHtml())
        ->toThrow(InvalidArgumentException::class, 'searchUsing() 只適用查詢資料源')
        ->and(fn () => Table::make([Column::make('name')])->records(42))
        ->toThrow(InvalidArgumentException::class, 'Table records 必須是')
        ->and(fn () => Table::make([Column::make('name')])->paginate(10, [20, 50]))
        ->toThrow(InvalidArgumentException::class, '必須包含在 options 中')
        ->and(fn () => SelectFilter::make('bad-name'))
        ->toThrow(InvalidArgumentException::class, 'Filter name 不合法');
});

it('accepts explicit state instead of the request', function () {
    tableRequest('/orders?search=ignored');

    $html = Table::make(orderColumns())
        ->query(TableOrder::query())
        ->state(['search' => 'C-003'])
        ->toHtml();

    expect(tableRowKeys($html))->toBe(['3'])
        ->and(TableState::fromArray(['search' => str_repeat('x', 300), 'direction' => 'sideways', 'sort' => 'a'])->search)
        ->toHaveLength(TableState::MAX_SEARCH_LENGTH);
});
