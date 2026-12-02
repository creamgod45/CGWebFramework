<?php

namespace App\Http\Controllers;

use App\Models\User;
use Cg\ComponentFramework\Cluster\Cluster;
use Cg\ComponentFramework\Component\Card\Card;
use Cg\ComponentFramework\Component\Chart\Chart;
use Cg\ComponentFramework\Component\Chart\ChartSeries;
use Cg\ComponentFramework\Component\Skeleton\Skeleton;
use Cg\ComponentFramework\Component\Table\Column;
use Cg\ComponentFramework\Component\Table\Filters\Filter;
use Cg\ComponentFramework\Component\Table\Table;
use Cg\ComponentFramework\Page\Page;
use Cg\ComponentFramework\Schema\Schema;
use Cg\ComponentFramework\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    use CanRenderCallSafely;

    public function index(?string $page = null)
    {
        $cluster = Cluster::make('dashboard')->pages([
            $this->getDashBoardDefault(),
            $this->getChartDashBoard(),
        ]);

        // 網址打錯就回 404，不要讓 activePage() 丟例外變成 500
        abort_if($page !== null && $cluster->page($page) === null, 404);

        return view('page.dashboard.index', [
            'page' => $cluster->activePage($page ?? 'default-dashboard'),
        ]);
    }

    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        abort_if(!in_array($method, ['page', 'components'], true), 404);

        if (isset($params['type']) && $params['type'] === 'chart') {
            return view('partials.dashboard.chart', [
                'slot' => Chart::make('season_ops')
                    ->title('每季 OPS')
                    ->column()                                  // 或 ->line()
                    ->categoryField('season')                   // X 軸：每列的 season 欄位
                    ->series([
                        ChartSeries::make('ops', 'OPS')->color('#34eb9e'),        // Y 值：每列的 eps 欄位
                    ])
                    ->exportable(['png','html','svg'])
                    ->zoomOutButton(false)
                    ->data([
                        ['season' => '2026 Q1', 'ops' => 1.2],
                        ['season' => '2026 Q2', 'ops' => 6.8],
                        ['season' => '2026 Q3', 'ops' => 10.1],
                    ])
            ]);
        }

        return view('partials.dashboard.renderCallSafely', []);
    }

    /**
     * @return Page
     */
    private function getDashBoardDefault(): Page
    {
        return Page::make('儀表板')
            ->key('default-dashboard')
            ->slug('default-dashboard')
            ->url(route('dashboard'))
            ->schemas([
                Schema::make([
                    Card::make('營收')->attribute('id', 'chart-skeleton')->body(
                        Skeleton::make('載入營收')->shape('rectangle')->dimensions('100%', 240)
                    )->renderObject('dashboard', ['render', 'state:read', 'state:write'])
                        ->renderAuto(DashboardController::class, params: [
                            'type' => 'chart',
                            'id' => 0
                        ])
                ])
            ]);
    }

    /**
     * @return Page|string|null
     */
    public function getChartDashBoard(): string|null|Page
    {
        return Page::make('圖表儀表板')
            ->key('dashboard-chart')
            ->slug('dashboard-chart')
            ->url(route('dashboard', 'dashboard-chart'))
            ->schemas([
                Schema::make([
                    Card::make('2')->body(
                        Chart::make('season_eps')
                            ->title('每季 EPS')
                            ->column()                                  // 或 ->line()
                            ->categoryField('season')                   // X 軸：每列的 season 欄位
                            ->series([
                                ChartSeries::make('eps', 'EPS'),        // Y 值：每列的 eps 欄位
                            ])
                            ->data([
                                ['season' => '2026 Q1', 'eps' => 3.2],
                                ['season' => '2026 Q2', 'eps' => 3.8],
                                ['season' => '2026 Q3', 'eps' => 4.1],
                            ]),
                    ),
                    Table::make()
                        ->records(User::query())
                        ->paginate(50)
                        ->hoverable()
                        ->stickyHeader()
                        ->columns([
                            Column::make('id', 'ID')->sortable()->toggleable(),
                            Column::make('name', 'Name')->sortable()->toggleable(),
                            Column::make('email', 'Email')->sortable()->toggleable(),
                            Column::make('email_verified_at', 'Email 驗證')->sortable()->toggleable(),
                            Column::make('created_at', '建立時間')->sortable()->toggleable(),
                            Column::make('updated_at', '建立時間')->sortable()->toggleable(hiddenByDefault: true),
                        ])
                        ->filters([
                            Filter::make('user')
                        ]),
                ])
            ]);
    }


}
