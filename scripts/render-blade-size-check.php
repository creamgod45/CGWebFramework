<?php

/**
 * 量 render-blade 各個片段的實際大小，判斷壓縮值不值得做。
 *
 *   docker exec filament-test-case php scripts/render-blade-size-check.php
 *
 * 三個數字的意義：
 *   原始    —— 現在網路上實際傳的位元組（若 nginx 沒開 gzip）
 *   gzip    —— 開了 gzip 之後的大小，零程式改動就能拿到
 *   壓空白  —— 在 gzip 之上再做 HTML minify 的效果，用來看邊際效益
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\NotifyController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UploadController;
use App\Models\Customer;
use App\Models\File;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ViewErrorBag;

// CLI 沒有 web middleware，這三件事要自己補
$request = app('request');

if (! $request->hasSession()) {
    $request->setLaravelSession(tap(app('session')->driver('array'))->start());
}

view()->share('errors', $request->session()->get('errors') ?: new ViewErrorBag);

// 片段內容大量依賴登入者（policy、view composer），沒登入量不到東西
$user = User::query()->oldest('id')->first();

if (! $user) {
    exit("資料庫沒有使用者，先跑 seeder。\n");
}

Auth::login($user);

$customer = Customer::query()->where('user_id', $user->id)->latest('id')->first();
$file = File::query()->where('user_id', $user->id)->latest('id')->first();

/** 只壓縮連續空白，不動 pre / textarea / script 的內容 —— 只是估值，不是真的要用 */
function squeeze(string $html): string
{
    return preg_replace('/>\s+</', '><', preg_replace('/\s+/', ' ', $html));
}

$cases = [
    ['customer list（清單整頁）', CustomerController::class, ['mode' => 'list']],
    ['customer form（新增）', CustomerController::class, ['mode' => 'form']],
    ['customer form（編輯）', CustomerController::class, ['mode' => 'form', 'id' => $customer?->id]],
    ['customer detail（明細區塊）', CustomerController::class, ['mode' => 'detail', 'id' => $customer?->id]],
    ['customer page（明細整頁）', CustomerController::class, ['mode' => 'page', 'id' => $customer?->id]],
    ['file list（清單整頁）', UploadController::class, ['mode' => 'list']],
    ['file page（明細整頁）', UploadController::class, ['mode' => 'page', 'id' => $file?->id]],
    ['profile page（整頁）', ProfileController::class, ['mode' => 'page']],
    ['notify toast', NotifyController::class, ['kind' => 'toast', 'message' => '測試訊息']],
];

printf("%-30s %10s %10s %8s %10s %8s\n", '片段', '原始', 'gzip', '壓縮率', '壓空白+gzip', '再省');
echo str_repeat('-', 82), PHP_EOL;

$totalRaw = 0;
$totalGzip = 0;

foreach ($cases as [$label, $class, $params]) {
    // id 是 null 表示資料庫沒有對應資料，跳過而不是報錯
    if (array_key_exists('id', $params) && $params['id'] === null) {
        printf("%-30s %s\n", $label, '（資料庫沒有對應資料，略過）');

        continue;
    }

    try {
        $html = app($class)->renderCallSafely(array_map('strval', $params), 'components')->render();
    } catch (Throwable $e) {
        printf("%-30s %s\n", $label, get_class($e).': '.$e->getMessage());

        continue;
    }

    $raw = strlen($html);
    $gzip = strlen(gzencode($html, 6));
    $min = strlen(gzencode(squeeze($html), 6));

    $totalRaw += $raw;
    $totalGzip += $gzip;

    printf(
        "%-30s %9s %9s %7s %11s %7s\n",
        $label,
        number_format($raw),
        number_format($gzip),
        round(100 - $gzip / $raw * 100).'%',
        number_format($min),
        $gzip > 0 ? round(100 - $min / $gzip * 100).'%' : '-'
    );
}

echo str_repeat('-', 82), PHP_EOL;

printf(
    "%-30s %9s %9s %7s\n\n",
    '合計',
    number_format($totalRaw),
    number_format($totalGzip),
    $totalRaw > 0 ? round(100 - $totalGzip / $totalRaw * 100).'%' : '-'
);

echo "「壓縮率」是開 gzip 就能拿到的，不用改任何程式。\n";
echo "「再省」是在 gzip 之上再做 HTML minify 的額外收益 —— 通常是個位數百分比，\n";
echo "而 minify 會踩到 <pre> / <textarea> / inline script 的換行，划不划算看這個數字。\n";
