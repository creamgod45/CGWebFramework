<?php

namespace App\Http\Controllers;

use App\Http\LinkerComponents\BudgetLinker;
use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;

class BudgetController extends Controller
{
    use CanRenderCallSafely;

    public function index()
    {
        // 第一頁直接嵌進頁面（@linkerRefSeed），前端載入就填好，不用再呼叫一次 show
        return view('pages.budget.index', ['budgetSeed' => BudgetLinker::page(auth()->id())]);
    }

    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        // /render-blade 這條路由本身是公開的（訪客頁面的 notify 要用），
        // 所以授權必須由 controller 自己負責，不能假設外面有 auth middleware
        abort_unless(auth()->check(), 403);

        abort_unless(in_array($params['mode'] ?? 'page', ['page', 'results'], true), 404);

        $budgetSeed = BudgetLinker::page(auth()->id());
        if (isset($params['mode'])) {
            if ($params['mode'] === 'page') {
                return view('partials.budget.index', ['params' => $params, 'mode' => $params['mode'], 'budgetSeed' => $budgetSeed]);
            }
            if ($params['mode'] === 'results') {
                return view('partials.budget.table', ['params' => $params, 'mode' => $params['mode'], 'budgetSeed' => $budgetSeed]);
            }
        }

        return view('pages.budget.callSafely', []);
    }
}
