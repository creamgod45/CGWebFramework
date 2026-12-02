<?php

namespace App\Demo;

use App\Component\Badge\Badge;
use App\Component\Heading\Heading;
use App\Component\Stack\Stack;
use App\Component\Table\Column;
use App\Component\Table\ColumnGroup;
use App\Component\Table\Filters\DateFilter;
use App\Component\Table\Filters\SelectFilter;
use App\Component\Table\Filters\TernaryFilter;
use App\Component\Table\Grouping\Group;
use App\Component\Table\Summaries\Average;
use App\Component\Table\Summaries\Formula;
use App\Component\Table\Summaries\Sum;
use App\Component\Table\Table;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Table 進階功能示範：兩張獨立的表格放在同一頁，各自的 query string 互不干擾。
 * 資料是記憶體中的陣列，不需要資料庫。
 */
final class TableDemo
{
    public function make(): Stack
    {
        return Stack::make([
            Heading::make('訂單明細')->level(2),
            $this->ordersTable(),
            Heading::make('方案比較（轉置）')->level(2),
            $this->plansTable(),
        ])->gap('lg');
    }

    public function ordersTable(): Table
    {
        return Table::make([
            Column::make('number', '單號')->searchable()->sortable()->copyable()->wrap(false),
            Column::make('customer', '客戶')->searchable()->sortable(),
            Column::make('region', '地區')->toggleable()->visibleFrom('md'),
            Column::make('status', '狀態')->badge(['已付款' => 'success', '待付款' => 'warning', '已退款' => 'danger']),
            ColumnGroup::make('金額', [
                Column::make('price', '單價')->numeric()->align('end')->sortable(),
                Column::make('qty', '數量')->align('end')->sortable()->summarize(Sum::make()),
                Column::make('subtotal', '小計')->formula('=price * qty')->numeric()->align('end')->sortable()
                    ->summarize([
                        Sum::make('本頁')->page(),
                        Sum::make(),
                        Formula::using('=ROUND(SUM(subtotal) * 1.05, 0)', '含稅'),
                    ]),
                Column::make('discount', '折扣後')->formula('=IF(qty >= 10, subtotal * 0.9, subtotal)')->numeric()->align('end'),
            ])->key('amount'),
            Column::make('paid', '已確認')->boolean()->align('center'),
            Column::make('created_at', '建立時間')->dateTime()->sortable()->toggleable(hiddenByDefault: true),
            Column::make('note', '備註')->collapsible()->placeholder('—'),
            Column::make('address', '收件地址')->collapsible(),
        ])
            ->records($this->orders())
            ->rowKey('number')
            ->queryStringIdentifier('orders')
            ->caption('訂單（記憶體資料源）')
            ->filters([
                SelectFilter::make('status', '狀態')->options(['已付款' => '已付款', '待付款' => '待付款', '已退款' => '已退款'])->multiple(),
                SelectFilter::make('region', '地區')->options(['北區' => '北區', '中區' => '中區', '南區' => '南區']),
                TernaryFilter::make('paid', '已確認'),
                DateFilter::make('created_at', '建立日期')
                    ->range('-30d')
                    ->presets(['-7d' => '最近 7 天', '-30d' => '最近 30 天']),
            ])
            ->groups([Group::make('region', '地區')->collapsible(), Group::make('status', '狀態')])
            ->defaultSort('number')
            ->paginate(8, [8, 16, 50])
            ->reorderableColumns()
            ->stickyHeader()
            ->stickyFooter()
            ->maxHeight('lg')
            ->stackOn('md')
            ->striped()
            ->detail(fn (array $order) => new HtmlString('<p class="text-sm text-slate-500">建立者：'.e($order['owner']).'</p>'));
    }

    /**
     * Linker 版表格：和 ordersTable() 同一份設定，但排序、篩選、換頁都走 Linker，
     * 由 render-blade 片段重畫（見 TableDemoController 與 TableDemo*Linker）。
     *
     * $query 是表格狀態的 query string（不可信）；Table 只會接受宣告過的排序欄位、
     * 篩選值與每頁筆數，其他一律忽略。
     */
    public function linkerTable(string $mode, string $query = ''): Table
    {
        parse_str($query, $input);

        return $this->ordersTable()
            ->queryStringIdentifier($mode)
            ->caption($mode === 'stateful' ? '訂單（Stateful Linker）' : '訂單（Stateless Linker）')
            ->linkerNavigation('navigate')
            ->request(Request::create(route('table-demo'), 'GET', $input));
    }

    public function plansTable(): Table
    {
        return Table::make([
            Column::make('price', '月費')->money('TWD')->summarize(Average::make('平均')),
            Column::make('seats', '席位')->numeric(),
            Column::make('storage', '儲存空間')->suffix(' GB'),
            Column::make('per_seat', '每席成本')->formula('=ROUND(price / seats, 1)'),
            Column::make('sso', 'SSO')->boolean(),
            Column::make('support', '支援')->formatStateUsing(fn (string $state) => Badge::make($state)->color('info')),
        ])
            ->records([
                ['name' => '入門', 'price' => 290, 'seats' => 3, 'storage' => 50, 'sso' => false, 'support' => 'Email'],
                ['name' => '團隊', 'price' => 990, 'seats' => 10, 'storage' => 500, 'sso' => true, 'support' => '工作日'],
                ['name' => '企業', 'price' => 4990, 'seats' => 100, 'storage' => 5000, 'sso' => true, 'support' => '24/7'],
            ])
            ->rowKey('name')
            ->queryStringIdentifier('plans')
            ->transpose()
            ->recordTitle('name')
            ->caption('方案比較');
    }

    /** @return Collection<int, array{number: string, customer: string, region: string, status: string, price: int, qty: int, paid: bool, created_at: string, note: string|null, address: string, owner: string}> */
    public function orders(): Collection
    {
        $customers = ['王小明', '陳美玲', '林志豪', '張雅婷', '李建宏', '黃怡君'];
        $regions = ['北區', '中區', '南區'];
        $statuses = ['已付款', '待付款', '已付款', '已退款', '已付款'];
        $orders = [];

        for ($i = 1; $i <= 30; $i++) {
            $orders[] = [
                'number' => sprintf('SO-%04d', 1000 + $i),
                'customer' => $customers[$i % 6],
                'region' => $regions[$i % 3],
                'status' => $statuses[$i % 5],
                'price' => [120, 450, 980, 60, 1500][$i % 5],
                'qty' => ($i * 7) % 15 + 1,
                'paid' => $statuses[$i % 5] === '已付款',
                // 相對今天：「最近 7 天」這類週期選項才一定落在 range('-30d') 之內
                'created_at' => now()->startOfDay()->subDays(($i * 7) % 30)->setTime(8 + $i % 10, 30)->format('Y-m-d H:i:s'),
                'note' => $i % 4 === 0 ? '需要發票' : null,
                'address' => $regions[$i % 3].'某路 '.$i.' 號',
                'owner' => ['Ada', 'Bob', 'Cyd'][$i % 3],
            ];
        }

        return collect($orders);
    }
}
