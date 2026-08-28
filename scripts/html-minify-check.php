<?php

/**
 * HtmlMinifier 的正確性檢查。
 *
 *   docker exec filament-test-case php scripts/html-minify-check.php
 *
 * 壓空白的風險不是「壓不夠」而是「壓壞」，而且壞掉的方式都很安靜：
 *   - 屬性值裡的雙空白被吃掉 → 使用者送出的資料被改，畫面看不出來
 *   - <script> 的換行被吃掉 → // 註解吃掉後面整行，功能靜默失效
 *   - inline 元素之間的空白被吃掉 → 兩個字黏在一起
 * 所以這裡的每一項都是針對一種壞法。
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UploadController;
use App\Models\Customer;
use App\Models\User;
use App\Support\HtmlMinifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ViewErrorBag;

$failed = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $failed;

    $failed += $ok ? 0 : 1;

    printf("  %s  %-46s %s\n", $ok ? 'OK  ' : 'FAIL', $label, $ok ? '' : $detail);
}

/** 期望值不符時把兩邊都印出來，空白差異用 · 標出來才看得見 */
function same(string $label, string $expected, string $actual): void
{
    // \x00 一定要顯示出來 —— 佔位符還原失敗時它是唯一的線索
    $show = fn (string $s) => str_replace(
        [' ', "\n", "\t", "\x00"],
        ['·', '⏎', '⇥', '␀'],
        $s
    );

    check($label, $expected === $actual, sprintf('預期 [%s] 實際 [%s]', $show($expected), $show($actual)));
}

/* ---------------------------------------------------------------- */
echo "\n[1] 不能碰的東西\n\n";

// 屬性值裡的空白是資料。壓掉等於改掉使用者送出的內容
same(
    '屬性值的連續空白原封不動',
    '<input value="a  b">',
    HtmlMinifier::compress('<input value="a  b">')
);

same(
    '屬性值裡的換行原封不動',
    "<input value=\"line1\nline2\">",
    HtmlMinifier::compress("<input value=\"line1\nline2\">")
);

// <pre> / <textarea> 的空白會顯示出來
$pre = "<pre>  keep\n    this  </pre>";
same('<pre> 內容原封不動', $pre, HtmlMinifier::compress($pre));

$textarea = "<textarea>\n  a  b\n</textarea>";
same('<textarea> 內容原封不動', $textarea, HtmlMinifier::compress($textarea));

// script 少了換行，// 註解會把後面整行吃掉 —— 這是最容易釀成災難的一項
$script = "<script>\n// 註解\nconst a = 1;\n</script>";
same('<script> 內容原封不動', $script, HtmlMinifier::compress($script));

$style = "<style>\n.a {\n  color: red;\n}\n</style>";
same('<style> 內容原封不動', $style, HtmlMinifier::compress($style));

// FileDrop 的自訂版型來源
$template = "<template data-filedrop-template>\n  <div>  x  </div>\n</template>";
same('<template> 內容原封不動', $template, HtmlMinifier::compress($template));

$conditional = '<!--[if IE]><p>  old  </p><![endif]-->';
same('條件註解原封不動', $conditional, HtmlMinifier::compress($conditional));

/* ---------------------------------------------------------------- */
echo "\n[2] inline 元素之間的空白\n\n";

// 這是 >\s+< → >< 那種寫法的災難點：拿掉就變成 "ab"
same(
    'inline 之間保留一個空白',
    '<span>a</span> <span>b</span>',
    HtmlMinifier::compress("<span>a</span>\n    <span>b</span>")
);

same(
    '原本沒有空白就不要生出一個',
    '<span>a</span><span>b</span>',
    HtmlMinifier::compress('<span>a</span><span>b</span>')
);

/* ---------------------------------------------------------------- */
echo "\n[3] 該壓的有壓到\n\n";

same(
    '縮排壓成一個空白',
    '<div> <p>x</p> </div>',
    HtmlMinifier::compress("<div>\n        <p>x</p>\n    </div>")
);

same(
    '多行開始標籤的屬性間空白壓成一個',
    '<div id="a" class="b c">x</div>',
    HtmlMinifier::compress("<div id=\"a\"\n     class=\"b c\">x</div>")
);

same(
    '文字節點內的連續空白壓成一個',
    '<p>hello world</p>',
    HtmlMinifier::compress("<p>hello    world</p>")
);

/* ---------------------------------------------------------------- */
echo "\n[4] 邊界\n\n";

same('空字串', '', HtmlMinifier::compress(''));
same('純空白', "  \n ", HtmlMinifier::compress("  \n "));

$mixed = "<div>\n <script>\n// x\n</script>\n <p>a  b</p>\n</div>";
$once = HtmlMinifier::compress($mixed);

check('冪等：壓兩次結果相同', $once === HtmlMinifier::compress($once), '第二次又動了東西');
check('佔位符沒有洩漏', ! str_contains($once, "\x00"), '輸出裡有 \x00，還原失敗');

/* ---------------------------------------------------------------- */
echo "\n[5] 接線\n\n";

check('config app.minify_html 預設開啟', config('app.minify_html') === true, '實際 '.var_export(config('app.minify_html'), true)
        .(config('app.minify_html') === null ? '（config 快取沒清？先跑 optimize:clear）' : ''));

$bootstrap = file_get_contents(dirname(__DIR__).'/bootstrap/app.php');
check('CompressHtmlResponse 已註冊在 web 群組', str_contains($bootstrap, 'CompressHtmlResponse::class'), '整頁回應不會被壓');

$controller = file_get_contents(dirname(__DIR__).'/app/Http/Controllers/RenderBladeController.php');
check('RenderBladeController 有壓片段', str_contains($controller, 'HtmlMinifier::compress'), 'render-blade 的 html 欄位沒被壓');

/* ---------------------------------------------------------------- */
echo "\n[6] 真實片段：省多少、有沒有壓壞\n\n";

$request = app('request');

if (! $request->hasSession()) {
    $request->setLaravelSession(tap(app('session')->driver('array'))->start());
}

view()->share('errors', $request->session()->get('errors') ?: new ViewErrorBag);

$user = User::query()->oldest('id')->first();

if (! $user) {
    echo "  INFO  資料庫沒有使用者，跳過\n";
} else {
    Auth::login($user);

    $customer = Customer::query()->where('user_id', $user->id)->latest('id')->first();

    /** 把所有 script / template 抽出來，用來確認壓縮前後完全一致 */
    $sensitive = function (string $html): string {
        preg_match_all('#<(script|template|pre|textarea|style)\b[^>]*>.*?</\1\s*>#is', $html, $m);

        return implode("\n---\n", $m[0]);
    };

    $cases = [
        ['customer form（含 FileDrop）', CustomerController::class, ['mode' => 'form', 'id' => $customer?->id]],
        ['customer list', CustomerController::class, ['mode' => 'list']],
        ['customer page', CustomerController::class, ['mode' => 'page', 'id' => $customer?->id]],
        ['file list', UploadController::class, ['mode' => 'list']],
        ['profile page（含 FileDrop）', ProfileController::class, ['mode' => 'page']],
    ];

    printf("  %-30s %9s %9s %7s %8s\n", '片段', '原始', '壓縮後', '省下', 'gzip 後');

    foreach ($cases as [$label, $class, $params]) {
        if (array_key_exists('id', $params) && $params['id'] === null) {
            printf("  %-30s %s\n", $label, '（沒有對應資料，略過）');

            continue;
        }

        try {
            $raw = app($class)->renderCallSafely(array_map('strval', $params), 'components')->render();
        } catch (Throwable $e) {
            check($label, false, get_class($e).': '.$e->getMessage());

            continue;
        }

        $min = HtmlMinifier::compress($raw);

        printf(
            "  %-30s %8s %8s %6s%% %7s%%\n",
            $label,
            number_format(strlen($raw)),
            number_format(strlen($min)),
            round(100 - strlen($min) / strlen($raw) * 100),
            round(100 - strlen(gzencode($min, 5)) / strlen(gzencode($raw, 5)) * 100)
        );

        check("  └ {$label}：script / template 未被改動", $sensitive($raw) === $sensitive($min), '壓壞了敏感區塊');
        check("  └ {$label}：沒有殘留佔位符", ! str_contains($min, "\x00"), '');
    }
}

/* ---------------------------------------------------------------- */
echo "\n", $failed === 0 ? "全部通過。\n" : "有 {$failed} 項未通過。\n";

exit($failed === 0 ? 0 : 1);
