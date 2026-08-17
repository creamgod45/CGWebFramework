<?php

namespace App\Http\Controllers;

use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;

/**
 * renderBlade 的實測用 Controller。
 *
 * 有 CanRenderCallSafely 才會通過 ViewControllerCallableRule 的白名單。
 */
class RenderDemoController extends Controller
{
    use CanRenderCallSafely;

    /** 實測頁本身 */
    public function index()
    {
        return view('pages.render-demo');
    }

    /** 被 /render-blade 呼叫時渲染的片段 */
    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        return view('pages.render-fragment', [
            'method' => $method,
            // params 是不可信輸入，只挑要的鍵，其餘丟掉
            'title' => $params['title'] ?? '(no title)',
            'renderedAt' => now()->format('H:i:s'),
        ]);
    }
}
