<?php

namespace App\Http\Controllers;

use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;

class BudgetController extends Controller
{
    use CanRenderCallSafely;

    public function index()
    {
        return view('pages.budget.index');
    }

    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        // /render-blade 這條路由本身是公開的（訪客頁面的 notify 要用），
        // 所以授權必須由 controller 自己負責，不能假設外面有 auth middleware
        abort_unless(auth()->check(), 403);

        abort_unless(($params['mode'] ?? 'page') === 'page', 404);
        if (isset($params['mode']) && $params['mode']) {
            return view('partials.budget.index', ['params' => $params, 'mode' => $params['mode']]);
        }

        return view('pages.budget.callSafely', []);
    }
}
