<?php

/**
 * render-blade 的安全防線回歸檢查。
 *
 *   docker exec filament-test-case php scripts/render-blade-security-check.php
 *
 * 檢查的四件事都是「靜態看不出來、壞掉也不會噴錯」的類型：
 *   1. /render-blade 路由沒掛 auth，所以需要登入的 controller 必須自己擋
 *   2. render-blade 插入的片段會重跑 <script>，未轉義輸出等於直接執行
 *   3. notify 的動作網址會被 location.assign()，scheme 必須收斂
 *   4. kill switch 的 env key 名稱要對得上
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\Notifications\ActionBuilder;
use App\Traits\CanRenderCallSafely;
use Illuminate\Support\Facades\Route;

$base = dirname(__DIR__);
$failed = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $failed;

    $failed += $ok ? 0 : 1;

    printf("  %s  %-52s %s\n", $ok ? 'OK  ' : 'FAIL', $label, $ok ? '' : $detail);
}

/* ---------------------------------------------------------------- */
echo "\n[1] renderCallSafely 的登入把關\n\n";

// /render-blade 本身是公開的（訪客頁面的 notify 要走它），
// 所以「需要登入才能看的 controller」必須在方法內自己 abort。
$needsAuth = [
    App\Http\Controllers\CustomerController::class,
    App\Http\Controllers\UploadController::class,
    App\Http\Controllers\ProfileController::class,
];

$route = collect(Route::getRoutes())->first(fn ($r) => $r->getName() === 'renderBlade');

check(
    '/render-blade 路由存在',
    $route !== null,
    '路由不見了'
);

if ($route) {
    $public = ! in_array('auth', $route->gatherMiddleware(), true);

    // 這不是錯誤，只是說明為什麼下面每支 controller 都要自己擋
    printf("  INFO  路由中介層：%s\n\n", implode(', ', $route->gatherMiddleware()) ?: '(無)');

    if (! $public) {
        printf("  INFO  路由已掛 auth，controller 內的 abort_unless 變成第二道保險\n\n");
    }
}

foreach ($needsAuth as $class) {
    $file = (new ReflectionClass($class))->getFileName();
    $method = new ReflectionMethod($class, 'renderCallSafely');
    $body = implode('', array_slice(
        file($file),
        $method->getStartLine() - 1,
        $method->getEndLine() - $method->getStartLine() + 1
    ));

    check(
        class_basename($class).'::renderCallSafely 有擋訪客',
        str_contains($body, 'auth()->check()') || str_contains($body, 'Auth::check()'),
        '缺少 abort_unless(auth()->check(), 403)'
    );
}

// 白名單本身：只有 use 了 trait 的 controller 進得來
$callable = [];
foreach (glob($base.'/app/Http/Controllers/*.php') as $path) {
    $class = "App\\Http\\Controllers\\".basename($path, ".php");

    if (class_exists($class) && in_array(CanRenderCallSafely::class, class_uses_recursive($class), true)) {
        $callable[] = class_basename($class);
    }
}

printf("\n  INFO  可被 /render-blade 呼叫的 controller：%s\n", implode(', ', $callable));

/* ---------------------------------------------------------------- */
echo "\n[2] 片段內的未轉義輸出\n\n";

// render-blade 回來的 HTML 會被 innerHTML 插入，且 renderBlade.js 會刻意
// 重建 <script> 節點執行。所以片段裡任何 {!! !!} 都是可執行的洞。
$allowed = [
    // 值來自 FileDropBuilder::template()，開發者寫死的字串，不接使用者輸入
    'resources/views/components/forms/file-drop.blade.php',
];

$raw = [];
$dirs = ['resources/views/partials', 'resources/views/pages', 'resources/views/components'];

foreach ($dirs as $dir) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base.'/'.$dir));

    foreach ($files as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        $rel = str_replace([$base.DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR], ['', '/'], $file->getPathname());

        foreach (file($file->getPathname()) as $no => $line) {
            if (str_contains($line, '{!!')) {
                $raw[] = [$rel, $no + 1, trim($line)];
            }
        }
    }
}

foreach ($raw as [$rel, $line, $code]) {
    check(
        "{!! !!} 於 {$rel}:{$line}",
        in_array($rel, $allowed, true),
        '未在允許清單內；片段會被 innerHTML 插入並重跑 script'
    );
}

if ($raw === []) {
    echo "  OK    沒有任何未轉義輸出\n";
}

/* ---------------------------------------------------------------- */
echo "\n[3] notify 動作網址的 scheme 白名單\n\n";

$vectors = [
    // [網址, 應該通過嗎]
    ['https://example.com/x', true],
    ['http://example.com/x', true],
    ['/customer/delete/1', true],
    ['javascript:alert(1)', false],
    ['JavaScript:alert(1)', false],
    ['  javascript:alert(1)  ', false],
    ['data:text/html,<script>alert(1)</script>', false],
    ['vbscript:msgbox(1)', false],
    ['//evil.example.com/x', false],
    ['', false],
];

foreach ($vectors as [$url, $expected]) {
    $actual = ActionBuilder::isSafeUrl($url);

    check(
        sprintf('isSafeUrl(%s)', $url === '' ? "''" : $url),
        $actual === $expected,
        sprintf('預期 %s，實際 %s', var_export($expected, true), var_export($actual, true))
    );
}

// 走完整 builder 一次，確認被拒絕的網址不會留在 payload 裡
$payload = (new ActionBuilder('confirm'))->url('javascript:alert(1)')->toArray();

check(
    'ActionBuilder 不會把 javascript: 寫進 payload',
    $payload['url'] === null,
    '實際：'.var_export($payload['url'], true)
);

/* ---------------------------------------------------------------- */
echo "\n[4] kill switch\n\n";

$config = file_get_contents($base.'/config/app.php');

preg_match("/'render_blade'\s*=>\s*env\('([^']+)'/", $config, $m);

check(
    'render_blade 讀的 env key 是 APP_RENDER_BLADE',
    ($m[1] ?? null) === 'APP_RENDER_BLADE',
    '實際：'.($m[1] ?? '(找不到)')
);

/* ---------------------------------------------------------------- */
echo "\n", $failed === 0
    ? "全部通過。\n"
    : "有 {$failed} 項未通過。\n";

exit($failed === 0 ? 0 : 1);
