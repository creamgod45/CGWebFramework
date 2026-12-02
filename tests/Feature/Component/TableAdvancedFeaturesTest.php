<?php

use App\Component\Table\Column;
use App\Component\Table\ColumnGroup;
use App\Component\Table\Columns\ImageColumn;
use App\Component\Table\Columns\SelectColumn;
use App\Component\Table\Columns\TextInputColumn;
use App\Component\Table\Columns\ToggleColumn;
use App\Component\Table\Formula\Expression;
use App\Component\Table\Formula\FormulaException;
use App\Component\Table\Grouping\Group;
use App\Component\Table\Summaries\Average;
use App\Component\Table\Summaries\Count;
use App\Component\Table\Summaries\Formula;
use App\Component\Table\Summaries\Sum;
use App\Component\Table\Table;
use App\Component\Table\TableResult;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Table\TableCustomer;
use Tests\Fixtures\Table\TableOrder;
use Tests\Fixtures\Table\TableOrderStatus;

function advancedRequest(string $uri): void
{
    app()->instance('request', Request::create($uri));
}

/** @return list<string> */
function advancedRowKeys(string $html): array
{
    preg_match_all('/<tr[^>]*data-row-key="([^"]+)"/', $html, $matches);

    return $matches[1];
}

/** @return list<string> 表頭 th 的 data-column 順序 */
function advancedHeaderKeys(string $html): array
{
    preg_match('/<thead>(.*?)<\/thead>/s', $html, $thead);
    preg_match_all('/<th[^>]*data-column="([^"]+)"/', $thead[1] ?? '', $matches);

    return $matches[1];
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
        $table->unsignedInteger('qty')->default(1);
        $table->unsignedInteger('position')->default(0);
        $table->string('note')->nullable();
        $table->timestamp('shipped_at')->nullable();
    });

    $ada = TableCustomer::create(['name' => 'Ada', 'tier' => 'gold']);
    $bob = TableCustomer::create(['name' => 'Bob', 'tier' => 'silver']);

    foreach ([
        [$ada, 'A-001', 'paid', 1200, 2, 3],
        [$bob, 'B-002', 'pending', 300, 1, 1],
        [$ada, 'A-003', 'paid', 4500, 3, 2],
        [$bob, 'B-004', 'refunded', 800, 4, 4],
    ] as [$customer, $number, $status, $total, $qty, $position]) {
        $customer->orders()->create([
            'number' => $number, 'status' => $status, 'is_paid' => $status === 'paid',
            'total' => $total, 'qty' => $qty, 'position' => $position,
        ]);
    }
});

it('keeps multiple tables independent even when they share column instances', function () {
    advancedRequest('/dash?a[search]=A-&b[sort]=total&b[direction]=desc');
    $number = Column::make('number')->searchable();
    $total = Column::make('total')->sortable();

    $a = Table::make([$number, $total])->query(TableOrder::query())->queryStringIdentifier('a');
    $b = Table::make([$number, $total])->query(TableOrder::query())->queryStringIdentifier('b');

    $first = $a->toHtml();
    $bHtml = $b->toHtml();
    $copy = $a->copy()->queryStringIdentifier('b');

    expect(advancedRowKeys($first))->toBe(['1', '3'])
        ->and(advancedRowKeys($bHtml))->toBe(['3', '1', '4', '2'])
        // 同一張表再渲染一次結果不變；副本改設定不影響原表。
        ->and($a->toHtml())->toBe($first)
        ->and(advancedRowKeys($copy->toHtml()))->toBe(['3', '1', '4', '2'])
        ->and(advancedRowKeys($a->toHtml()))->toBe(['1', '3']);
});

it('resolves data without rendering and runs lifecycle hooks', function () {
    advancedRequest('/orders');
    $seen = null;

    $result = Table::make([Column::make('number'), Column::make('total')])
        ->query(TableOrder::query())
        ->modifyQueryUsing(fn ($query) => $query->where('total', '>', 500))
        ->modifyQueryUsing(fn ($query, $state, $table) => $query->orderByDesc('total'))
        ->afterResolve(function (TableResult $result) use (&$seen): void {
            $seen = count($result->rows);
        })
        ->resolve();

    expect(array_map(fn ($order) => $order->number, $result->records()))->toBe(['A-003', 'A-001', 'B-004'])
        ->and($seen)->toBe(3);
});

it('evaluates excel-like formulas safely with references, functions and errors', function () {
    $resolve = fn (string $ref) => ['price' => 120, 'qty' => 3, 'customer.discount' => 0.1, 'name' => 'ada'][$ref] ?? null;

    expect(Expression::parse('=price * qty')->evaluate($resolve))->toBe(360)
        ->and(Expression::parse('=IF(qty >= 3, price * qty * 0.9, 0)')->evaluate($resolve))->toBe(324.0)
        ->and(Expression::parse('=ROUND([customer.discount] * price, 1)')->evaluate($resolve))->toBe(12.0)
        ->and(Expression::parse('="#" & UPPER(name) & " x" & qty')->evaluate($resolve))->toBe('#ADA x3')
        ->and(Expression::parse('=2^3^2')->evaluate($resolve))->toBe(512)
        ->and(Expression::parse('=IF(qty = 0, 1/0, 7)')->evaluate($resolve))->toBe(7)
        ->and(Expression::parse('=IF(a > b, [c.d], SUM(e))')->references())->toBe(['a', 'b', 'c.d', 'e'])
        ->and(fn () => Expression::parse('=price *'))->toThrow(FormulaException::class, '公式意外結束')
        ->and(fn () => Expression::parse('=system("ls")'))->toThrow(FormulaException::class, '未知函式 SYSTEM')
        ->and(fn () => Expression::parse('=1/0')->evaluate($resolve))->toThrow(FormulaException::class, '除以零');
});

it('renders formula columns, chained formulas and excel error values in cells', function () {
    advancedRequest('/x');

    $html = Table::make([
        Column::make('price')->numeric(),
        Column::make('qty'),
        Column::make('subtotal', '小計')->formula('=price * qty')->numeric(),
        Column::make('taxed', '含稅')->formula('=ROUND(subtotal * 1.05, 0)'),
        Column::make('unit', '單位成本')->formula('=price / qty'),
        Column::make('loop')->formula('=loop + 1'),
    ])->records([
        ['price' => 1000, 'qty' => 3],
        ['price' => 50, 'qty' => 0],
    ])->toHtml();

    expect($html)
        ->toContain('3,000')
        ->toContain('3150')
        ->toContain('#DIV/0!')
        ->toContain('#CYCLE!')
        ->toContain('class="cg-table__formula-error"');
});

it('sorts and searches formula columns in memory but rejects them on database sources', function () {
    advancedRequest('/x?sort=subtotal&direction=desc');
    $columns = fn () => [
        Column::make('number'),
        Column::make('subtotal')->formula('=total * qty')->sortable(),
    ];

    $memory = Table::make($columns())->records(TableOrder::all())->toHtml();

    expect(advancedRowKeys($memory))->toBe(['3', '4', '1', '2'])
        ->and(fn () => Table::make($columns())->query(TableOrder::query())->toHtml())
        ->toThrow(InvalidArgumentException::class, '公式欄位 [subtotal] 無法在資料庫排序');
});

it('summarizes columns in the footer with database aggregates and page totals', function () {
    advancedRequest('/orders?search=A-');
    DB::enableQueryLog();

    $html = Table::make([
        Column::make('number')->searchable()->summarize(Count::make()),
        Column::make('total', '金額')->money('TWD')->summarize([
            Sum::make(),
            Sum::make('本頁')->page(),
            Average::make(),
        ]),
    ])->query(TableOrder::query())->paginate(1)->toHtml();

    $queries = collect(DB::getQueryLog())->pluck('query');

    expect($html)
        ->toContain('<tfoot>')
        ->toContain('本頁小計')
        ->toContain('總計')
        ->toContain('$5,700')   // A-001 + A-003 全部（資料庫聚合）
        ->toContain('$1,200')   // 本頁只有 A-001
        ->toContain('$2,850')   // 平均
        ->and($queries->filter(fn ($sql) => str_contains($sql, 'sum("total")'))->count())->toBe(1)
        ->and($queries->filter(fn ($sql) => str_contains($sql, 'avg("total")'))->count())->toBe(1);
});

it('computes formula summaries over the page and rejects database-only impossibilities', function () {
    advancedRequest('/x');

    $html = Table::make([
        Column::make('number'),
        Column::make('subtotal')->formula('=total * qty')->summarize([
            Sum::make()->page(),
            Formula::using('=ROUND(SUM(subtotal) / COUNT(subtotal), 0)', '平均小計'),
        ]),
    ])->query(TableOrder::query())->toHtml();

    expect($html)
        ->toContain('19400')        // 2400 + 300 + 13500 + 3200
        ->toContain('平均小計')
        ->toContain('4850')
        ->and(fn () => Table::make([Column::make('subtotal')->formula('=total * qty')->summarize(Sum::make())])
            ->query(TableOrder::query())->toHtml())
        ->toThrow(InvalidArgumentException::class, '無法在資料庫彙總');
});

it('groups rows with titles counts and per-group subtotals', function () {
    advancedRequest('/orders');

    $html = Table::make([
        Column::make('number')->sortable(),
        Column::make('total')->summarize(Sum::make()),
    ])->query(TableOrder::query())
        ->groupBy(Group::make('status', '狀態')->collapsible())
        ->defaultSort('number', 'desc')
        ->toHtml();

    preg_match_all('/data-table-group="([^"]+)"/', $html, $groups);

    expect($groups[1])->toBe(['paid', 'pending', 'refunded'])
        ->and(advancedRowKeys($html))->toBe(['3', '1', '2', '4'])   // 組內依 number desc
        ->and($html)
        ->toContain('已付款')        // enum label() 當群組標題
        ->toContain('2 筆')
        ->toContain('cg-table__group-summary')
        ->toContain('5700')
        ->toContain('data-table-group-toggle');
});

it('lets users pick declared groups only through the query string', function () {
    $table = fn () => Table::make([Column::make('number')])
        ->query(TableOrder::query())
        ->groups([Group::make('status', '狀態'), Group::make('customer.name', '客戶')]);

    advancedRequest('/orders?group=customer.name');
    $byCustomer = $table()->toHtml();

    advancedRequest('/orders?group=note');
    $rejected = $table()->toHtml();

    preg_match_all('/data-table-group="([^"]+)"/', $byCustomer, $groups);

    expect($groups[1])->toBe(['Ada', 'Bob'])
        ->and($byCustomer)->toContain('依客戶分組')
        ->and($rejected)->not->toContain('data-table-group=');
});

it('adds relation aggregate columns that can be sorted', function () {
    advancedRequest('/customers?sort=orders_sum_total&direction=desc');

    $html = Table::make([
        Column::make('name'),
        Column::make('orders_count', '訂單數')->counts('orders'),
        Column::make('orders_sum_total', '訂單金額')->sum('orders', 'total')->sortable(),
    ])->model(TableCustomer::class)->toHtml();

    expect(advancedRowKeys($html))->toBe(['1', '2'])
        ->and($html)->toContain('5700')->toContain('1100');
});

it('renders column groups as two header rows and keeps reordering inside groups', function () {
    advancedRequest('/orders?order[]=total&order[]=qty&order[]=amount&order[]=number');

    $html = Table::make([
        Column::make('number', '單號'),
        ColumnGroup::make('金額', [
            Column::make('qty', '數量'),
            Column::make('total', '金額'),
        ])->key('amount'),
    ])->query(TableOrder::query())->reorderableColumns()->toHtml();

    expect($html)
        ->toContain('scope="colgroup" colspan="2"')
        ->toContain('rowspan="2"')
        ->toContain('data-table-layout="complex"')
        // 第一列：群組排到單號前面；第二列：群組內 total 在 qty 前面。
        ->and(strpos($html, 'data-column-group="amount"'))->toBeLessThan(strpos($html, 'data-column="number"'))
        ->and(advancedHeaderKeys($html))->toBe(['number', 'total', 'qty']);
});

it('reorders simple columns from the url and supports per-row colspan', function () {
    advancedRequest('/orders?order[]=total&order[]=number');

    $ordered = Table::make([Column::make('number'), Column::make('status'), Column::make('total')])
        ->query(TableOrder::query())->reorderableColumns()->toHtml();

    advancedRequest('/orders');
    $spanned = Table::make([
        Column::make('number')->colspan(fn ($order) => $order->status === TableOrderStatus::Refunded ? 3 : 1),
        Column::make('status'),
        Column::make('total'),
    ])->query(TableOrder::query())->toHtml();

    expect(advancedHeaderKeys($ordered))->toBe(['total', 'number', 'status'])
        ->and($ordered)->toContain('data-table-layout="simple"')->toContain('draggable="true"')
        ->and($spanned)->toMatch('/data-column="number"[^>]*colspan="3"/')
        ->and(substr_count($spanned, 'data-column="total" data-label'))->toBe(3);
});

it('transposes records into columns', function () {
    advancedRequest('/compare');

    $html = Table::make([
        Column::make('number', '單號'),
        Column::make('total', '金額')->summarize(Sum::make()),
    ])->query(TableOrder::query()->whereKey([1, 2]))
        ->transpose()
        ->recordTitle('number')
        ->toHtml();

    expect($html)
        ->toContain('cg-table--transposed')
        ->toMatch('/<th scope="row"[^>]*>\s*單號/')
        ->toMatch('/<th scope="col" class="cg-table__heading" data-row-key="1">A-001<\/th>/')
        ->toContain('總計')
        ->toContain('1500')
        ->and(fn () => Table::make([Column::make('number')])->records([['number' => 1]])->transpose()->groupBy('number')->toHtml())
        ->toThrow(InvalidArgumentException::class, '轉置表格不支援');
});

it('paginates with limit offset or cursor without counting rows', function () {
    advancedRequest('/orders?sort=total&direction=asc');
    DB::enableQueryLog();

    $simple = Table::make([Column::make('number'), Column::make('total')->sortable()])
        ->query(TableOrder::query())->paginate(2)->simplePagination()->toHtml();
    $cursor = Table::make([Column::make('number'), Column::make('total')->sortable()])
        ->query(TableOrder::query())->paginate(2)->cursorPagination()->toHtml();

    $counts = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains(strtolower($sql), 'count('));

    expect(advancedRowKeys($simple))->toBe(['2', '4'])
        ->and(advancedRowKeys($cursor))->toBe(['2', '4'])
        ->and($counts)->toBeEmpty()
        ->and($cursor)->toContain('cursor=')->toContain('rel="next"')
        ->and($simple)->toContain('page=2');
});

it('follows a cursor to the next page', function () {
    advancedRequest('/orders?sort=total&direction=asc');
    $first = Table::make([Column::make('total')->sortable()])->query(TableOrder::query())->paginate(2)->cursorPagination()->resolve();
    $cursor = $first->paginator->nextCursor()->encode();

    advancedRequest('/orders?sort=total&direction=asc&cursor='.$cursor);
    $second = Table::make([Column::make('total')->sortable()])->query(TableOrder::query())->paginate(2)->cursorPagination()->resolve();

    expect(array_map(fn ($o) => $o->total, $second->records()))->toBe([1200, 4500]);
});

function encodedCursor(array $parameters): string
{
    return rtrim(strtr(base64_encode((string) json_encode($parameters)), '+/', '-_'), '=');
}

it('treats tampered cursors as the first page instead of failing or injecting sql', function (string $cursor) {
    $make = fn () => Table::make([Column::make('total')->sortable()])->query(TableOrder::query())->paginate(2)->cursorPagination();

    advancedRequest('/orders?sort=total&direction=asc');
    $firstPage = array_map(fn ($o) => $o->id, $make()->resolve()->records());

    advancedRequest('/orders?sort=total&direction=asc&cursor='.urlencode($cursor));
    DB::flushQueryLog();
    DB::enableQueryLog();
    $records = array_map(fn ($o) => $o->id, $make()->resolve()->records());
    $queries = collect(DB::getQueryLog());

    expect($records)->toBe($firstPage)
        ->and($queries->pluck('query')->implode(' '))->not->toContain('OR 1=1')->not->toContain('secret');
})->with([
    'missing sort column' => fn () => encodedCursor(['table_orders.id' => 2, '_pointsToNextItems' => true]),
    'null value' => fn () => encodedCursor(['total' => null, 'table_orders.id' => 2, '_pointsToNextItems' => true]),
    'array value' => fn () => encodedCursor(['total' => ['1 OR 1=1'], 'table_orders.id' => 2, '_pointsToNextItems' => true]),
    'non boolean direction' => fn () => encodedCursor(['total' => 1, 'table_orders.id' => 2, '_pointsToNextItems' => 'yes']),
    'extra column key only' => fn () => encodedCursor(['secret) OR 1=1 --' => 1, '_pointsToNextItems' => true]),
    'not base64 json' => fn () => 'garbage!!',
    'oversized' => fn () => str_repeat('A', 5000),
]);

it('binds injection strings in a cursor as plain values', function () {
    advancedRequest('/orders?sort=total&direction=asc&cursor='.encodedCursor([
        'total' => '0) OR 1=1 --',
        'table_orders.id' => "1' OR '1'='1",
        'injected) OR 1=1 --' => 'x',
        '_pointsToNextItems' => true,
    ]));
    DB::flushQueryLog();
    DB::enableQueryLog();

    Table::make([Column::make('total')->sortable()])->query(TableOrder::query())->paginate(2)->cursorPagination()->resolve();
    $select = collect(DB::getQueryLog())->last();

    expect($select['query'])->not->toContain('OR 1=1')->not->toContain('injected')
        ->and($select['bindings'])->toContain('0) OR 1=1 --')->toContain("1' OR '1'='1");
});

it('reads the page and cursor from the table request rather than the global request', function () {
    advancedRequest('/orders?sort=total&direction=asc');
    $first = Table::make([Column::make('total')->sortable()])->query(TableOrder::query())->paginate(2)->cursorPagination()->resolve();
    $cursor = $first->paginator->nextCursor()->encode();

    advancedRequest('/elsewhere');
    $cursorTable = Table::make([Column::make('total')->sortable()])->query(TableOrder::query())->paginate(2)->cursorPagination()
        ->request(Request::create('/orders?sort=total&direction=asc&cursor='.$cursor));
    $pageTable = Table::make([Column::make('total')->sortable()])->query(TableOrder::query())->paginate(2)
        ->request(Request::create('/orders?sort=total&direction=asc&page=2'));
    $collectionTable = Table::make([Column::make('n')])->records([['n' => 1], ['n' => 2], ['n' => 3]])->paginate(2)
        ->request(Request::create('/orders?page=2'));

    expect(array_map(fn ($o) => $o->total, $cursorTable->resolve()->records()))->toBe([1200, 4500])
        ->and(array_map(fn ($o) => $o->total, $pageTable->resolve()->records()))->toBe([1200, 4500])
        ->and(array_column($collectionTable->resolve()->records(), 'n'))->toBe([3]);
});

it('outputs copy buttons responsive columns stacking and sticky regions', function () {
    advancedRequest('/orders');

    $html = Table::make([
        Column::make('number', '單號')->copyable(),
        Column::make('note', '備註')->visibleFrom('lg'),
    ])->query(TableOrder::query()->whereKey(1))
        ->stackOn('md')->stickyHeader()->stickyFooter()->maxHeight('md')
        ->toHtml();

    expect($html)
        ->toContain('data-table-copy="A-001" hidden')
        ->toContain('cg-table-col--from-lg')
        ->toContain('cg-table--stack-md')
        ->toContain('data-label="單號"')
        ->toContain('cg-table--sticky-header')
        ->toContain('cg-table--sticky-footer')
        ->toContain('cg-table-scroll--md')
        ->toContain('data-table-live');
});

it('renders editable preview and view type column subclasses', function () {
    advancedRequest('/orders');

    $html = Table::make([
        TextInputColumn::make('qty', '數量')->type('number')->linkerUpdate('updateCell', ['table' => 'orders']),
        SelectColumn::make('status', '狀態')->options(TableOrderStatus::class),
        ToggleColumn::make('is_paid', '已付款'),
        ImageColumn::make('note', '圖')->circular(),
    ])->query(TableOrder::query()->whereKey(1))->toHtml();

    $safe = Table::make([ImageColumn::make('img')->preview()])
        ->records([['img' => '/a.png'], ['img' => 'javascript:alert(1)']])->toHtml();

    preg_match('/data-linker-bind="([^"]+)"/', $html, $binding);
    $bind = json_decode(html_entity_decode($binding[1], ENT_QUOTES | ENT_HTML5), true);

    expect($bind[0])->toMatchArray(['call' => 'updateCell', 'on' => 'change', 'value' => 'value'])
        ->and($bind[0]['extra'])->toBe(['table' => 'orders', 'row' => 1, 'column' => 'qty'])
        ->and($html)
        ->toContain('type="number"')
        ->toContain('<option value="paid" selected>已付款</option>')
        ->toContain('<input type="hidden" name="is_paid[1]" value="0">')
        ->toContain('role="switch"')
        ->toContain('checked')
        ->and($safe)
        ->toContain('src="/a.png"')
        ->toContain('target="_blank" rel="noopener noreferrer"')
        ->not->toContain('javascript:');
});

it('renders row reordering controls and persists only scoped keys', function () {
    advancedRequest('/orders');

    $html = Table::make([Column::make('number'), Column::make('total')->sortable()])
        ->query(TableOrder::query())
        ->reorderable('position', 'reorderRows', ['table' => 'orders'])
        ->toHtml();

    advancedRequest('/orders?sort=total&direction=desc');
    $paused = Table::make([Column::make('number'), Column::make('total')->sortable()])
        ->query(TableOrder::query())->reorderable('position', 'reorderRows')->toHtml();

    $updated = Table::persistOrder(TableOrder::where('customer_id', 1), [3, 1, 2], 'position');

    expect(advancedRowKeys($html))->toBe(['2', '3', '1', '4'])   // 依 position 預設排序
        ->and($html)
        ->toContain('data-table-row-handle')
        ->toContain('data-table-reorder-form')
        ->toContain('<input type="hidden" name="order[]" value="2">')
        ->toContain('&quot;args&quot;:&quot;form&quot;')
        ->and($paused)->not->toContain('data-table-row-handle')->toContain('暫停拖曳')
        ->and($updated)->toBe(2)   // id 2 屬於其他客戶，不會被更新
        ->and(TableOrder::orderBy('id')->pluck('position')->all())->toBe([2, 1, 1, 4]);
});

it('renders the table demo page with two independent tables', function () {
    config(['cg-components.showcase.enabled' => true]);

    $this->get('/table-demo?orders[search]=SO-100&plans[search]=x')
        ->assertOk()
        ->assertSee('data-table-layout="complex"', false)
        ->assertSee('cg-table--transposed', false)
        ->assertSee('<tfoot>', false)
        ->assertSee('value="SO-100"', false);

    config(['cg-components.showcase.enabled' => false]);
    $this->get('/table-demo')->assertNotFound();
});
