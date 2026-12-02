<?php

use App\Component\Badge\Badge;
use App\Component\Card\Card;
use App\Component\Pagination\Pagination as PaginationComponent;
use App\Component\Table\Column;
use App\Component\Table\Table;
use App\Http\Controllers\CalculatorDemoController;
use App\Schema\Entries;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\HtmlString;

it('renders typed table columns nested state and safe formatted cells', function () {
    $html = Table::make([
        Column::make('id', '#')->align('end')->wrap(false),
        Column::make('user.name', '使用者'),
        Column::make('status', '狀態')->formatStateUsing(
            fn (string $state) => Badge::make($state)->color('success'),
        ),
        Column::make('secret', '隱藏')->hidden(),
    ])->records([
        ['id' => 10, 'user' => ['name' => '<王小明>'], 'status' => '啟用', 'secret' => 'x'],
        ['id' => 20, 'user' => ['name' => '陳小華'], 'status' => '啟用', 'secret' => 'y'],
    ])->rowKey('id')->caption('使用者清單')->striped()->compact()->toHtml();

    expect($html)
        ->toContain('data-component="table"')
        ->toContain('<caption')
        ->toContain('使用者清單')
        ->toContain('cg-table--striped')
        ->toContain('cg-table--compact')
        ->toContain('data-row-key="10"')
        ->toContain('data-row-key="20"')
        ->toContain('&lt;王小明&gt;')
        ->toContain('data-component="badge"')
        ->toContain('cg-table-cell--end')
        ->toContain('cg-table-cell--nowrap')
        ->not->toContain('隱藏')
        ->not->toContain('secret');
});

it('supports custom state resolution placeholders and trusted html', function () {
    $html = Table::make([
        Column::make('display', '顯示')->stateUsing(
            fn (object $record) => $record->first.' '.$record->last,
        ),
        Column::make('note', '備註')->placeholder('—'),
        Column::make('action', '動作')->formatStateUsing(
            fn () => new HtmlString('<button type="button" data-trusted>查看</button>'),
        ),
    ])->records([
        (object) ['id' => 1, 'first' => 'Ada', 'last' => 'Lovelace', 'note' => null],
    ])->rowKey(fn (object $record) => $record->id)->toHtml();

    expect($html)
        ->toContain('Ada Lovelace')
        ->toContain('—')
        ->toContain('<button type="button" data-trusted>查看</button>');
});

it('renders accessible empty tables and composes into entries schemas', function () {
    $table = Table::make([
        Column::make('name', '名稱'),
        Column::make('email', '信箱'),
    ])->records([])->label('空白使用者清單')->emptyState('目前沒有使用者');

    $html = Entries::make([$table])->toHtml();

    expect($html)
        ->toContain('data-schema="entries"')
        ->toContain('cg-visually-hidden')
        ->toContain('空白使用者清單')
        ->toContain('colspan="2"')
        ->toContain('目前沒有使用者');
});

it('creates safe url and linker sorting controls with aria sort state', function () {
    $urlTable = Table::make([
        Column::make('name', '名稱')
            ->sortable(fn (Column $column, string $direction) => '/users?sort='.$column->key().'&direction='.$direction)
            ->sortDirection('asc'),
    ])->records([['name' => 'Ada']])->toHtml();

    $linkerTable = Table::make([
        Column::make('created_at', '建立時間')
            ->linkerSort('sortRows', ['source' => 'users'])
            ->sortDirection('desc'),
    ])->records([['created_at' => '2026-09-09']])->toHtml();

    preg_match('/data-linker-bind="([^"]+)"/', $linkerTable, $matches);
    $binding = json_decode(
        html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    expect($urlTable)
        ->toContain('aria-sort="ascending"')
        ->toContain('href="/users?sort=name&amp;direction=desc"')
        ->and($linkerTable)
        ->toContain('aria-sort="descending"')
        ->and($binding)->toBe([[
            'call' => 'sortRows',
            'on' => 'click',
            'extra' => ['source' => 'users', 'column' => 'created_at', 'direction' => 'asc'],
            'prevent' => true,
        ]]);
});

it('rejects invalid table definitions row identities and cell values', function () {
    expect(fn () => Table::make([Card::make('不是欄位')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Table\\Contracts\\TableColumnNode')
        ->and(fn () => Column::make('bad key', '錯誤'))
        ->toThrow(InvalidArgumentException::class, 'Column key 不合法')
        ->and(fn () => Table::make()->toHtml())
        ->toThrow(InvalidArgumentException::class, '至少需要一個可見')
        ->and(fn () => Table::make([Column::make('name')])->records(fn () => 'not iterable')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'records 必須是 iterable')
        ->and(fn () => Table::make([Column::make('name')])->records([
            ['id' => 1, 'name' => 'A'],
            ['id' => 1, 'name' => 'B'],
        ])->rowKey('id')->toHtml())
        ->toThrow(InvalidArgumentException::class, '重複 row key [1]')
        ->and(fn () => Table::make([Column::make('value')])->records([['value' => []]])->toHtml())
        ->toThrow(InvalidArgumentException::class, 'cell 值必須')
        ->and(fn () => Column::make('name')->sortable('javascript:alert(1)')->headingData())
        ->toThrow(InvalidArgumentException::class, 'sort URL 不安全')
        ->and(fn () => Column::make('name')->sortable('mailto:admin@example.com')->headingData())
        ->toThrow(InvalidArgumentException::class, 'sort URL 不安全')
        ->and(fn () => Column::make('name')->align('middle'))
        ->toThrow(InvalidArgumentException::class, 'align');
});

it('renders length-aware pagination ranges links and result summary', function () {
    $paginator = new LengthAwarePaginator(
        range(21, 30),
        total: 56,
        perPage: 10,
        currentPage: 3,
        options: ['path' => '/users', 'pageName' => 'page'],
    );

    $html = PaginationComponent::make($paginator)
        ->key('users-pages')
        ->onEachSide(1)
        ->label('使用者分頁')
        ->toHtml();

    expect($html)
        ->toContain('data-component="pagination"')
        ->toContain('aria-label="使用者分頁"')
        ->toContain('href="/users?page=2"')
        ->toContain('href="/users?page=4"')
        ->toContain('rel="prev"')
        ->toContain('rel="next"')
        ->toContain('aria-current="page">3</span>')
        ->toContain('21–30 / 56')
        ->toContain('cg-pagination__ellipsis');
});

it('supports renderBlade and linker pagination without replacing real urls', function () {
    $paginator = new LengthAwarePaginator(
        range(1, 10),
        total: 30,
        perPage: 10,
        currentPage: 1,
        options: ['path' => '/reports'],
    );

    $rendered = PaginationComponent::make($paginator)
        ->renderPagesWith(CalculatorDemoController::class, '#results', params: ['filter' => 'open'])
        ->toHtml();
    $linked = PaginationComponent::make($paginator)
        ->linkerPaginate('goToPage', ['scope' => 'reports'])
        ->toHtml();

    expect($rendered)
        ->toContain('href="/reports?page=2"')
        ->toContain('data-render-blade-object="pagination-')
        ->toContain('data-render-allow="render"')
        ->toContain('data-cg-event="renderBlade"')
        ->toContain('data-param-filter="open"')
        ->toContain('data-param-page="2"')
        ->toContain('data-render-target="#results"')
        ->and($linked)
        ->toContain('data-linker-bind=')
        ->toContain('href="/reports?page=2"');
});

it('handles simple and single-page paginators and table composition', function () {
    $simple = new Paginator([1, 2, 3], perPage: 2, currentPage: 2, options: ['path' => '/events']);
    $single = new LengthAwarePaginator([1], total: 1, perPage: 10, currentPage: 1, options: ['path' => '/one']);

    $simpleHtml = PaginationComponent::make($simple)->toHtml();
    $tableHtml = Table::make([Column::make('id', '#')])
        ->records([['id' => 1]])
        ->pagination(PaginationComponent::make($single)->hideWhenSinglePage(false))
        ->toHtml();

    expect($simpleHtml)
        ->toContain('第 2 頁')
        ->toContain('href="/events?page=1"')
        ->toContain('href="/events?page=3"')
        ->and(PaginationComponent::make($single)->toHtml())->toBe('')
        ->and($tableHtml)->toContain('data-component="pagination"');
});

it('validates pagination configuration and generated urls', function () {
    $safe = new LengthAwarePaginator([1], 20, 10, 1, ['path' => '/safe']);
    $unsafe = new LengthAwarePaginator([1], 20, 10, 1, ['path' => 'javascript:alert(1)']);
    $mail = new LengthAwarePaginator([1], 20, 10, 1, ['path' => 'mailto:admin@example.com']);

    expect(fn () => PaginationComponent::make(fn () => 'invalid')->toHtml())
        ->toThrow(InvalidArgumentException::class, '必須回傳 Laravel Paginator')
        ->and(fn () => PaginationComponent::make($safe)->onEachSide(11))
        ->toThrow(InvalidArgumentException::class, '介於 0 到 10')
        ->and(fn () => PaginationComponent::make($safe)->label(''))
        ->toThrow(InvalidArgumentException::class, 'label 不可為空')
        ->and(fn () => PaginationComponent::make($unsafe)->toHtml())
        ->toThrow(InvalidArgumentException::class, '不安全的 URL')
        ->and(fn () => PaginationComponent::make($mail)->toHtml())
        ->toThrow(InvalidArgumentException::class, '不安全的 URL')
        ->and(fn () => PaginationComponent::make($safe)
            ->linkerPaginate('page')
            ->renderPagesWith(CalculatorDemoController::class, '#results'))
        ->toThrow(InvalidArgumentException::class, '不可同時設定');
});
