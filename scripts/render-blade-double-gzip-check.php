<?php

/**
 * 「應用層再壓一次」到底划不划算 —— 用實際 payload 量。
 *
 *   docker exec filament-test-case php scripts/render-blade-double-gzip-check.php
 *
 * 比較三種做法在網路上真正傳出去的位元組：
 *
 *   A 現況        JSON 原樣送出，nginx 用 Content-Encoding: gzip 壓
 *   B 應用層壓縮  html 先 gzip 再 base64 塞進 JSON，nginx 照樣會再壓一次
 *                 （因為回應沒有 Content-Encoding，nginx 不知道裡面已經壓過）
 *   C 自送編碼    PHP 自己 gzencode 整個 JSON 並設 Content-Encoding: gzip，
 *                 nginx 偵測到已有編碼會跳過不壓
 *
 * 順便量 PHP 端的壓縮耗時，因為 C 的意義只在於「把工作從 nginx 搬到 PHP」。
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

$request = app('request');

if (! $request->hasSession()) {
    $request->setLaravelSession(tap(app('session')->driver('array'))->start());
}

view()->share('errors', $request->session()->get('errors') ?: new ViewErrorBag);

$user = User::query()->oldest('id')->first();

if (! $user) {
    exit("資料庫沒有使用者。\n");
}

Auth::login($user);

$customer = Customer::query()->where('user_id', $user->id)->latest('id')->first();
$file = File::query()->where('user_id', $user->id)->latest('id')->first();

/** 把 html 包成 RenderBladeController 實際回傳的那個結構 */
function envelope(string $html, array $extra = []): string
{
    return json_encode(array_merge([
        'method' => 'components',
        'name' => 'App\Http\Controllers\CustomerController',
        'target' => '#customer-form-host',
        'html' => $html,
        'key' => str_repeat('x', 64),
    ], $extra), JSON_UNESCAPED_UNICODE);
}

$cases = [
    ['customer list', CustomerController::class, ['mode' => 'list']],
    ['customer form（編輯）', CustomerController::class, ['mode' => 'form', 'id' => $customer?->id]],
    ['customer page', CustomerController::class, ['mode' => 'page', 'id' => $customer?->id]],
    ['file list', UploadController::class, ['mode' => 'list']],
    ['file page', UploadController::class, ['mode' => 'page', 'id' => $file?->id]],
    ['profile page', ProfileController::class, ['mode' => 'page']],
    ['notify toast', NotifyController::class, ['kind' => 'toast', 'message' => '測試訊息']],
];

printf("%-24s %9s %9s %9s %9s %8s\n", '片段', 'JSON', 'A 現況', 'B 應用層', 'C 自送', 'B vs A');
echo str_repeat('-', 76), PHP_EOL;

$sum = ['json' => 0, 'a' => 0, 'b' => 0, 'c' => 0];
$cpu = ['a' => 0.0, 'b' => 0.0];

foreach ($cases as [$label, $class, $params]) {
    if (array_key_exists('id', $params) && $params['id'] === null) {
        printf("%-24s %s\n", $label, '（沒有對應資料，略過）');

        continue;
    }

    try {
        $html = app($class)->renderCallSafely(array_map('strval', $params), 'components')->render();
    } catch (Throwable $e) {
        printf("%-24s %s\n", $label, get_class($e).': '.$e->getMessage());

        continue;
    }

    // A：JSON 原樣，nginx 壓
    $jsonA = envelope($html);

    $t = hrtime(true);
    $a = strlen(gzencode($jsonA, 5));          // nginx 的 gzip_comp_level 5
    $cpu['a'] += (hrtime(true) - $t) / 1e6;

    // B：html 先壓再 base64，JSON 變小但 base64 膨脹 33%，nginx 還是會再壓一次
    $t = hrtime(true);
    $packed = base64_encode(gzencode($html, 6));
    $jsonB = envelope('', ['html' => null, 'html_gz' => $packed]);
    $b = strlen(gzencode($jsonB, 5));
    $cpu['b'] += (hrtime(true) - $t) / 1e6;

    // C：PHP 自己壓整個 JSON 並設 Content-Encoding，nginx 跳過
    $c = strlen(gzencode($jsonA, 6));

    $sum['json'] += strlen($jsonA);
    $sum['a'] += $a;
    $sum['b'] += $b;
    $sum['c'] += $c;

    printf(
        "%-24s %8s %8s %8s %8s %7s\n",
        $label,
        number_format(strlen($jsonA)),
        number_format($a),
        number_format($b),
        number_format($c),
        sprintf('%+d%%', round(($b / $a - 1) * 100))
    );
}

echo str_repeat('-', 76), PHP_EOL;

printf(
    "%-24s %8s %8s %8s %8s %7s\n\n",
    '合計',
    number_format($sum['json']),
    number_format($sum['a']),
    number_format($sum['b']),
    number_format($sum['c']),
    $sum['a'] > 0 ? sprintf('%+d%%', round(($sum['b'] / $sum['a'] - 1) * 100)) : '-'
);

printf("PHP 壓縮耗時   A（只有 nginx 做，PHP 不花）%.2f ms 等值\n", $cpu['a']);
printf("               B（PHP 要做 gzip + base64）  %.2f ms\n\n", $cpu['b']);

echo "A 欄是現在線上實際傳的位元組。\n";
echo "B 欄如果不是明顯小於 A，應用層壓縮就是純虧 —— 多花 PHP CPU、除錯看不到內容。\n";
echo "C 欄與 A 幾乎相同（同一份資料同樣壓一次），差別只是誰花 CPU。\n";

// brotli 有裝的話一併看，它是唯一可能真的比 gzip 好一截的選項
if (function_exists('brotli_compress')) {
    $br = 0;

    foreach ($cases as [$label, $class, $params]) {
        if (array_key_exists('id', $params) && $params['id'] === null) {
            continue;
        }

        try {
            $html = app($class)->renderCallSafely(array_map('strval', $params), 'components')->render();
            $br += strlen(brotli_compress(envelope($html), 5));
        } catch (Throwable) {
            continue;
        }
    }

    printf(
        "\nbrotli（comp 5）合計 %s bytes，比 gzip 再省 %d%%\n",
        number_format($br),
        $sum['a'] > 0 ? round(100 - $br / $sum['a'] * 100) : 0
    );
} else {
    echo "\nbrotli 擴充未安裝。它是唯一可能真的贏過 gzip 的方向（同樣是傳輸層，前端照樣自動解）。\n";
}
