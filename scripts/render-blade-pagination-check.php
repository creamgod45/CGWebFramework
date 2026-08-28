<?php

/**
 * 重畫過的片段裡，分頁連結要指回目標頁，而且點擊由 renderBlade 接管。
 *
 *   docker exec filament-test-case php scripts/render-blade-pagination-check.php
 *
 * 這條規則壞掉的症狀很難從模板看出來，因為**第一次載入是對的**：
 * 一般 GET /customer/index 的 paginator 路徑就是 /customer/index。
 * 只有片段被重畫過（例如建立成功後回 render.fragment 換掉清單）之後，
 * 連結才會變成 /render-blade?page=2 —— 點下去是 GET /render-blade → 405。
 *
 * 所以驗的是「透過 render-blade 端點渲染出來的 HTML」，不是模板本身。
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\IssueController;
use App\Http\Controllers\RenderBladeController;
use App\Http\LinkerComponents\IssueLinker;
use App\Http\Requests\RenderBladeRequest;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;

$failed = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $failed;

    $failed += $ok ? 0 : 1;

    printf("  %s  %-42s %s\n", $ok ? 'OK  ' : 'FAIL', $label, $ok ? '' : $detail);
}

$user = User::first();

if ($user === null) {
    echo "沒有使用者，跳過\n";
    exit(0);
}

Auth::login($user);
Session::start();
View::share('errors', new ViewErrorBag);
config(['app.render_blade' => true]);

// 每頁一筆：兩張單就有第二頁，不用為了測分頁塞一堆資料
config(['issue.per_page' => 1]);
$perPage = 1;

$created = [];
$linker = IssueLinker::mountNew($user->id);

foreach (['分頁檢查甲', '分頁檢查乙'] as $subject) {
    $linker->dispatch('save', [
        'subject' => $subject,
        'description' => '分頁檢查用',
        'product' => 'core',
        'category' => 'bug',
        'customer_id' => null,
        'files' => '',
    ], $user->id);

    $created[] = Issue::where('subject', $subject)->latest('id')->value('id');
}

if (count(array_filter($created)) < 2) {
    echo "  --    建不出測試資料，跳過\n";
    exit(0);
}

/** 走真正的端點：驗證 → 消耗 token → 渲染 */
function renderFragment(?string $url, array $params = ['mode' => 'results']): string
{
    $request = RenderBladeRequest::createFrom(Request::create(
        'http://localhost/render-blade',
        'POST',
        array_filter([
            'name' => IssueController::class,
            'method' => 'components',
            'target' => '#issue-list-results',
            'params' => $params,
            'url' => $url,
            'key' => RenderBladeController::issue(),
        ], fn ($value) => $value !== null)
    ));

    $request->setContainer(app());
    app()->instance('request', $request);
    $request->validateResolved();

    return app(RenderBladeController::class)->renderBlade($request)->getData(true)['html'];
}

function hrefs(string $html): array
{
    preg_match_all('/href="([^"]*page=[^"]*)"/i', $html, $m);

    return array_values(array_unique($m[1]));
}

/* 連結指回目標頁，而不是 render-blade 端點 -------------------------- */

$html = renderFragment('http://localhost/issue/index?page=2');
$links = hrefs($html);
$joined = implode(' ', $links);

check('有分頁連結可以驗', $links !== [], '模板沒有輸出 page 連結');
check('連結不再指向 render-blade', ! str_contains($joined, 'render-blade'), $joined);
check('連結指向目標頁', str_contains($joined, '/issue/index?'), $joined);
// 沒填的篩選不該出現在網址裡（bridgeFilters 過濾空值）
check('網址沒有空的篩選參數', ! preg_match('/[?&](keyword|status|product)=(&|$)/', $joined), $joined);
check('頁碼取自 url 的 ?page=', Paginator::resolveCurrentPage() === 2, (string) Paginator::resolveCurrentPage());

/* 點擊由 renderBlade 接管，但 href 還在（中鍵、無 JS 都要能用） ------ */

check('連結帶 renderBlade 觸發屬性', str_contains($html, 'data-cg-event="renderBlade"'));
check('連結帶要去的頁碼', (bool) preg_match('/data-param-page="\d+"/', $html));
check('連結帶注入點', str_contains($html, 'data-render-target="#issue-list-results"'));
check('用的是我們的模板', str_contains($html, 'cg-pager'));

/* 沒帶 render / target 就只換樣式，不接管 --------------------------- */

$plain = View::make('components.pagination.render-blade', [
    'paginator' => Issue::where('user_id', $user->id)->paginate($perPage),
])->render();

check('沒給 render 就不接管', ! str_contains($plain, 'data-cg-event'), '不該憑空接管');
check('沒給 render 也有樣式與連結', str_contains($plain, 'cg-pager') && str_contains($plain, 'page='));

/* params.page 優先於 url 的 ?page= --------------------------------- */

renderFragment('http://localhost/issue/index?page=2', ['mode' => 'results', 'page' => '1']);

check('params.page 蓋過 url 的頁碼', Paginator::resolveCurrentPage() === 1, (string) Paginator::resolveCurrentPage());

/* 兩邊的前提：前端要真的送 url、內建模板要真的被換掉 ---------------- */

$js = file_get_contents(__DIR__.'/../resources/js/renderBlade.js');

check(
    'renderBlade 一律送 url',
    str_contains($js, "body.append('url', String(config.url || window.location.href))"),
    '只在 page 模式送的話，components 重畫出來的連結還是壞的'
);

check(
    '內建模板已被換掉',
    Paginator::$defaultView === 'components.pagination.render-blade',
    Paginator::$defaultView
);

/* 清理 --------------------------------------------------------------- */

Issue::whereIn('id', array_filter($created))->delete();

check('測試資料已清除', Issue::whereIn('id', array_filter($created))->doesntExist());

echo "\n".($failed === 0 ? "全部通過\n" : "$failed 項失敗\n");

exit($failed === 0 ? 0 : 1);
