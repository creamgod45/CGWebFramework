<?php

/**
 * 兩件事的回歸檢查：
 *   1. @renderInline —— 伺服器端就地渲染，省掉第二趟請求
 *   2. token 池 —— 併發與多分頁不再互相打死
 *
 *   docker exec filament-test-case php scripts/render-blade-inline-check.php
 *
 * 這兩項壞掉的症狀都不明顯：inline 失效只會多一次請求（畫面正常），
 * token 池退回單值只有在併發時才炸，平常點一下看不出來。
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\RenderBladeController;
use App\Models\Customer;
use App\Models\User;
use App\Support\RenderAttributes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ViewErrorBag;

$failed = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $failed;

    $failed += $ok ? 0 : 1;

    printf("  %s  %-52s %s\n", $ok ? 'OK  ' : 'FAIL', $label, $ok ? '' : $detail);
}

function contents(string $path): string
{
    return file_get_contents(dirname(__DIR__).'/'.$path);
}

// CLI 沒跑 web middleware
$request = app('request');

if (! $request->hasSession()) {
    $request->setLaravelSession(tap(app('session')->driver('array'))->start());
}

view()->share('errors', $request->session()->get('errors') ?: new ViewErrorBag);

/* ---------------------------------------------------------------- */
echo "\n[1] @renderInline\n\n";

check(
    'directive 已註冊',
    array_key_exists('renderInline', Blade::getCustomDirectives()),
    '@renderInline 會被當成純文字輸出'
);

check(
    'RenderAttributes::inline() 存在',
    method_exists(RenderAttributes::class, 'inline'),
    ''
);

// 白名單不能只在 debug 開 —— inline 不經過 ViewControllerCallableRule
try {
    RenderAttributes::inline(LocaleController::class);
    check('沒有 trait 的 controller 被擋下', false, '任何 controller 都能被 inline 呼叫');
} catch (InvalidArgumentException) {
    check('沒有 trait 的 controller 被擋下', true);
} catch (Throwable $e) {
    check('沒有 trait 的 controller 被擋下', false, '丟的是 '.get_class($e).'，不是 InvalidArgumentException');
}

/* ---------------------------------------------------------------- */
echo "\n[2] 頁面片段改用 inline\n\n";

foreach ([
    'customer' => 'resources/views/partials/customer/page.blade.php',
    'file' => 'resources/views/partials/file/page.blade.php',
] as $module => $path) {
    $blade = contents($path);

    check("{$module} page 用 @renderInline", str_contains($blade, '@renderInline('), '還在用 @renderAuto');

    // 註解裡會提到 @renderAuto，所以要看的是「有沒有真的用它產生屬性」
    check(
        "{$module} page 不再有 @renderAuto 呼叫",
        ! preg_match('/^\s*@renderAuto\(/m', $blade),
        '仍會發第二趟請求'
    );
}

/* ---------------------------------------------------------------- */
echo "\n[3] 實際渲染：內容要在第一趟就到齊\n\n";

$user = User::query()->oldest('id')->first();

if (! $user) {
    echo "  INFO  資料庫沒有使用者，跳過渲染驗證\n";
} else {
    Auth::login($user);

    $customer = Customer::query()->where('user_id', $user->id)->latest('id')->first();

    if (! $customer) {
        echo "  INFO  這個使用者沒有客戶資料，跳過渲染驗證\n";
    } else {
        try {
            $page = app(CustomerController::class)
                ->renderCallSafely(['id' => (string) $customer->id, 'mode' => 'page'], 'page')
                ->render();

            $detail = app(CustomerController::class)
                ->renderCallSafely(['id' => (string) $customer->id, 'mode' => 'detail'], 'components')
                ->render();

            check('page 輸出不含 data-render-auto', ! str_contains($page, 'data-render-auto'), '瀏覽器還是會補一趟請求');
            check('page 輸出含 customer-detail 區塊', str_contains($page, 'customer-detail'), 'inline 沒有渲染出內容');
            check('page 已內含客戶名稱', str_contains($page, e($customer->name)), '明細內容不在第一趟裡');

            // page 現在應該約等於「原本的殼 + detail」，用長度粗略驗證內容真的併進去了
            printf(
                "  INFO  page %s bytes、detail %s bytes（合併前是兩趟）\n",
                number_format(strlen($page)),
                number_format(strlen($detail))
            );
        } catch (Throwable $e) {
            check('page 片段渲染成功', false, get_class($e).': '.$e->getMessage());
        }
    }
}

/* ---------------------------------------------------------------- */
echo "\n[4] token 池\n\n";

Session::forget(RenderBladeController::key());

$a = RenderBladeController::issue();
$b = RenderBladeController::issue();

check('兩個分頁各自的 token 同時有效', RenderBladeController::validateValue($a) && RenderBladeController::validateValue($b), '這是多分頁失效的成因');

check('消耗 A 之後 B 還在', RenderBladeController::consume($a) && RenderBladeController::validateValue($b), '舊版就是這裡把 B 弄死');

check('A 不能再用一次', RenderBladeController::consume($a) === false, '一次性語意破了');

check('沒發過的值一律拒絕', RenderBladeController::validateValue(str_repeat('z', 64)) === false, '');
check('空值與非字串一律拒絕', ! RenderBladeController::validateValue('') && ! RenderBladeController::validateValue(null), '');

// 池子要有上限，否則長時間開著的 session 會無限膨脹
Session::forget(RenderBladeController::key());

$issued = [];
for ($i = 0; $i < 40; $i++) {
    $issued[] = RenderBladeController::issue();
}

$pool = Session::get(RenderBladeController::key());

check('池子有上限', is_array($pool) && count($pool) <= 16, '實際 '.(is_array($pool) ? count($pool) : gettype($pool)).' 個');
check('最新的 token 一定有效', RenderBladeController::validateValue(end($issued)), '');
check('最舊的 token 已被淘汰', ! RenderBladeController::validateValue($issued[0]), '超過上限沒有淘汰');

// 舊版 session 存的是單一字串，升級後不能直接炸
Session::put(RenderBladeController::key(), 'legacy-single-token-value');

check('吸收舊版的單值 session', RenderBladeController::validateValue('legacy-single-token-value'), '升級後舊 session 會直接 422');

/* ---------------------------------------------------------------- */
echo "\n", $failed === 0 ? "全部通過。\n" : "有 {$failed} 項未通過。\n";

exit($failed === 0 ? 0 : 1);
