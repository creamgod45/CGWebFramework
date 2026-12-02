<?php

namespace App\Http\Controllers;

use App\Demo\TableDemo;
use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;

final class TableDemoController extends Controller
{
    use CanRenderCallSafely;

    /** 表格狀態 query string 的長度上限；render-blade 的 params 每個值最多 2048 字。 */
    public const MAX_QUERY_LENGTH = 2000;

    /** @var array<string, string> 模式 => 表格所在容器的 id */
    public const TARGETS = [
        'stateless' => 'table-demo-stateless',
        'stateful' => 'table-demo-stateful',
    ];

    public function __invoke(TableDemo $demo): View
    {
        abort_unless(config('cg-components.showcase.enabled'), 404);

        return view('pages.table-demo', ['content' => $demo->make(), 'hideApplicationMenu' => true]);
    }

    /**
     * render-blade 片段：Linker 版表格。
     *
     * params 是不可信輸入：只挑 mode 與 query，query 交給 Table 依白名單解析
     * （排序、篩選值、每頁筆數都必須是宣告過的選項）。
     */
    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        abort_unless(config('cg-components.showcase.enabled'), 404);

        $mode = (string) ($params['mode'] ?? '');
        abort_unless(array_key_exists($mode, self::TARGETS), 404);

        $query = (string) ($params['query'] ?? '');
        abort_if(strlen($query) > self::MAX_QUERY_LENGTH, 422);

        return view('pages.table-demo-fragment', ['table' => app(TableDemo::class)->linkerTable($mode, $query)]);
    }

    /**
     * render.fragment 動作的參數：重畫指定模式的表格。
     *
     * @return array{target: string, name: class-string, params: array<string, string>}
     */
    public static function fragment(string $mode, string $query): array
    {
        return [
            'target' => '#'.self::TARGETS[$mode],
            'name' => self::class,
            'params' => array_filter(['mode' => $mode, 'query' => $query], static fn (string $value): bool => $value !== ''),
        ];
    }
}
