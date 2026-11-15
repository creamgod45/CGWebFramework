<?php

/*
 * 原 scripts/render-blade-security-check.php。都是「靜態看不出來、壞掉也不會噴錯」的類型：
 *   1. /render-blade 路由沒掛 auth，需要登入的 controller 必須自己擋
 *   2. render-blade 插入的片段會重跑 <script>，未轉義輸出等於直接執行
 *   3. notify 的動作網址會被 location.assign()，scheme 必須收斂
 *   4. kill switch 的 env key 名稱要對得上
 */

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UploadController;
use App\Support\Notifications\ActionBuilder;
use Illuminate\Support\Facades\Route;

it('keeps the render-blade route registered', function () {
    expect(Route::getRoutes()->getByName('renderBlade'))->not->toBeNull();
});

it('makes every login-only controller reject guests itself', function (string $class) {
    $method = new ReflectionMethod($class, 'renderCallSafely');
    $body = implode('', array_slice(
        file($method->getFileName()),
        $method->getStartLine() - 1,
        $method->getEndLine() - $method->getStartLine() + 1,
    ));

    expect(str_contains($body, 'auth()->check()') || str_contains($body, 'Auth::check()'))
        ->toBeTrue(class_basename($class).'::renderCallSafely 缺少 abort_unless(auth()->check(), 403)');
})->with([CustomerController::class, UploadController::class, ProfileController::class]);

it('has no unescaped output in fragments that render-blade injects', function () {
    // 值來自 FileDropBuilder::template()，開發者寫死的字串，不接使用者輸入
    $allowedFiles = ['resources/views/components/forms/file-drop.blade.php'];

    $safePatterns = [
        // 先逃逸再 nl2br：e() 之後不可能有標籤，nl2br 只會插入 <br />
        '/\{!!\s*nl2br\(\s*e\(/',
        // CG Component／Cluster 節點經由自己的 Blade view 渲染（資料在元件 view 內逃逸），等同 {{ $node }}
        '/\{!!\s*\$\w+->toHtml\(\)\s*!!\}/',
    ];

    $base = base_path();
    $violations = [];

    foreach (['resources/views/partials', 'resources/views/pages', 'resources/views/components'] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base.'/'.$dir)) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $relative = str_replace([$base.DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR], ['', '/'], $file->getPathname());

            if (in_array($relative, $allowedFiles, true)) {
                continue;
            }

            // Blade 註解裡的 {!! 是在講「不要這樣寫」；註解可以跨行，要記狀態
            $inComment = false;

            foreach (file($file->getPathname()) as $number => $line) {
                $scan = $line;

                if ($inComment) {
                    $close = strpos($scan, '--}}');

                    if ($close === false) {
                        continue;
                    }

                    $scan = substr($scan, $close + 4);
                    $inComment = false;
                }

                $scan = preg_replace('/\{\{--.*?--\}\}/s', '', $scan);

                if (($open = strpos($scan, '{{--')) !== false) {
                    $inComment = true;
                    $scan = substr($scan, 0, $open);
                }

                if (! str_contains($scan, '{!!')) {
                    continue;
                }

                $safe = collect($safePatterns)->contains(fn (string $pattern) => preg_match($pattern, $scan));

                if (! $safe) {
                    $violations[] = "{$relative}:".($number + 1).'  '.trim($scan);
                }
            }
        }
    }

    expect($violations)->toBe([]);
});

it('only lets safe URL schemes into notify actions', function (string $url, bool $safe) {
    expect(ActionBuilder::isSafeUrl($url))->toBe($safe);
})->with([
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
]);

it('drops a rejected URL from the action payload', function () {
    expect((new ActionBuilder('confirm'))->url('javascript:alert(1)')->toArray()['url'])->toBeNull();
});

it('reads the render-blade kill switch from APP_RENDER_BLADE', function () {
    preg_match("/'render_blade'\s*=>\s*env\('([^']+)'/", regressionSource('config/app.php'), $match);

    expect($match[1] ?? null)->toBe('APP_RENDER_BLADE');
});
