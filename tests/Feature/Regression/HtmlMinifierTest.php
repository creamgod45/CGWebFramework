<?php

/*
 * 原 scripts/html-minify-check.php。
 *
 * 壓空白的風險不是「壓不夠」而是「壓壞」，而且壞掉的方式都很安靜：
 *   - 屬性值裡的雙空白被吃掉 → 使用者送出的資料被改，畫面看不出來
 *   - <script> 的換行被吃掉 → // 註解吃掉後面整行，功能靜默失效
 *   - inline 元素之間的空白被吃掉 → 兩個字黏在一起
 */

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UploadController;
use App\Models\User;
use App\Support\HtmlMinifier;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('leaves whitespace that carries meaning untouched', function (string $html) {
    expect(HtmlMinifier::compress($html))->toBe($html);
})->with([
    '屬性值的連續空白' => '<input value="a  b">',
    '屬性值裡的換行' => "<input value=\"line1\nline2\">",
    '<pre>' => "<pre>  keep\n    this  </pre>",
    '<textarea>' => "<textarea>\n  a  b\n</textarea>",
    '<script>（// 註解靠換行結束）' => "<script>\n// 註解\nconst a = 1;\n</script>",
    '<style>' => "<style>\n.a {\n  color: red;\n}\n</style>",
    '<template>（FileDrop 自訂版型）' => "<template data-filedrop-template>\n  <div>  x  </div>\n</template>",
    '條件註解' => '<!--[if IE]><p>  old  </p><![endif]-->',
    '純空白' => "  \n ",
    '空字串' => '',
]);

it('collapses whitespace where it is safe', function (string $input, string $expected) {
    expect(HtmlMinifier::compress($input))->toBe($expected);
})->with([
    'inline 之間保留一個空白' => ["<span>a</span>\n    <span>b</span>", '<span>a</span> <span>b</span>'],
    '原本沒有空白就不生出來' => ['<span>a</span><span>b</span>', '<span>a</span><span>b</span>'],
    '縮排壓成一個空白' => ["<div>\n        <p>x</p>\n    </div>", '<div> <p>x</p> </div>'],
    '多行開始標籤的屬性' => ["<div id=\"a\"\n     class=\"b c\">x</div>", '<div id="a" class="b c">x</div>'],
    '文字節點的連續空白' => ['<p>hello    world</p>', '<p>hello world</p>'],
]);

it('is idempotent and never leaks placeholders', function () {
    $once = HtmlMinifier::compress("<div>\n <script>\n// x\n</script>\n <p>a  b</p>\n</div>");

    expect(HtmlMinifier::compress($once))->toBe($once)
        ->and($once)->not->toContain("\x00");
});

it('is wired into full pages and render-blade fragments', function () {
    expect(config('app.minify_html'))->toBeTrue()
        ->and(regressionSource('bootstrap/app.php'))->toContain('CompressHtmlResponse::class')
        ->and(regressionSource('app/Http/Controllers/RenderBladeController.php'))->toContain('HtmlMinifier::compress');
});

it('keeps scripts, templates and preformatted blocks intact in real fragments', function (string $class, array $params) {
    $user = User::factory()->create();
    $customer = regressionCustomer($user);

    $this->actingAs($user);
    regressionRenderContext();

    $params = array_map(fn ($value) => $value === ':customer' ? (string) $customer->id : $value, $params);
    $raw = app($class)->renderCallSafely($params, 'components')->render();
    $min = HtmlMinifier::compress($raw);

    $sensitive = function (string $html): string {
        preg_match_all('#<(script|template|pre|textarea|style)\b[^>]*>.*?</\1\s*>#is', $html, $matches);

        return implode("\n---\n", $matches[0]);
    };

    expect($sensitive($min))->toBe($sensitive($raw))
        ->and($min)->not->toContain("\x00")
        ->and(strlen($min))->toBeLessThanOrEqual(strlen($raw));
})->with([
    'customer form（含 FileDrop）' => [CustomerController::class, ['mode' => 'form', 'id' => ':customer']],
    'customer list' => [CustomerController::class, ['mode' => 'list']],
    'customer page' => [CustomerController::class, ['mode' => 'page', 'id' => ':customer']],
    'file list' => [UploadController::class, ['mode' => 'list']],
    'profile page（含 FileDrop）' => [ProfileController::class, ['mode' => 'page']],
]);
