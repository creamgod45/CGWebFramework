<?php

use App\Providers\LinkerServiceProvider;
use App\Support\Linker\LinkerAction;
use App\Support\Linker\RegistrationWriter;
use Illuminate\View\Compilers\BladeCompiler;

/*
|--------------------------------------------------------------------------
| Linker 的註冊表與產生器
|--------------------------------------------------------------------------
| 兩張表（元件別名、動作）是這套機制的全部攻擊面，所以它們是手寫的
| array literal，不做自動掃描。產生器只負責「把那一行寫對」——
| 這裡測的就是「寫對」與「寫不進去時老實說」。
*/

function scratchFile(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'linker');

    file_put_contents($path, $contents);

    return $path;
}

/* RegistrationWriter ---------------------------------------------------- */

it('把新的一行插在標記上面，縮排跟著標記', function () {
    $path = scratchFile(implode("\n", [
        'LinkerRegistry::registerMany([',
        "    'customer' => CustomerLinker::class,",
        '    // make:linker',
        ']);',
    ]));

    $result = (new RegistrationWriter($path))
        ->insertBefore('// make:linker', "'order' => OrderLinker::class,", "'order' =>");

    expect($result)->toBe(RegistrationWriter::CREATED)
        ->and(file_get_contents($path))->toBe(implode("\n", [
            'LinkerRegistry::registerMany([',
            "    'customer' => CustomerLinker::class,",
            "    'order' => OrderLinker::class,",
            '    // make:linker',
            ']);',
        ]));

    unlink($path);
});

it('已經註冊過就不再插一次', function () {
    $path = scratchFile("[\n    'order' => OrderLinker::class,\n    // make:linker\n]");
    $before = file_get_contents($path);

    $result = (new RegistrationWriter($path))
        ->insertBefore('// make:linker', "'order' => Other::class,", "'order' =>");

    expect($result)->toBe(RegistrationWriter::EXISTS)
        ->and(file_get_contents($path))->toBe($before);

    unlink($path);
});

it('找不到標記就什麼都不做', function () {
    // 有人把標記刪了。猜一個位置寫進去比不寫更糟 —— 指令會改成印出來給人貼
    $path = scratchFile("[\n    'customer' => CustomerLinker::class,\n]");
    $before = file_get_contents($path);

    $result = (new RegistrationWriter($path))
        ->insertBefore('// make:linker', "'order' => OrderLinker::class,", "'order' =>");

    expect($result)->toBe(RegistrationWriter::MISSING_MARKER)
        ->and(file_get_contents($path))->toBe($before);

    unlink($path);
});

it('docblock 裡提到指令名稱不會被當成標記', function () {
    /*
     * 實際踩過的 bug：原本用 str_contains 比對，於是 provider docblock 裡
     * 那句「php artisan make:linker Order」先被命中，註冊被寫進註解中間。
     *
     * 最難查的地方是它**沒有任何症狀** —— 檔案在 /** *\/ 裡面照樣能跑，
     * 只是別名明明加了卻叫不動。
     */
    $path = scratchFile(implode("\n", [
        '/**',
        ' *   php artisan make:linker Order',
        ' */',
        'LinkerRegistry::registerMany([',
        '    // make:linker',
        ']);',
    ]));

    (new RegistrationWriter($path))
        ->insertBefore('// make:linker', "'order' => OrderLinker::class,", "'order' =>");

    expect(file_get_contents($path))->toBe(implode("\n", [
        '/**',
        ' *   php artisan make:linker Order',
        ' */',
        'LinkerRegistry::registerMany([',
        "    'order' => OrderLinker::class,",
        '    // make:linker',
        ']);',
    ]));

    unlink($path);
});

it('元件的標記不會命中動作的標記', function () {
    // 'make:linker' 是 'make:linker-action' 的前綴，包含比對會插錯張表
    $path = scratchFile("[\n    // make:linker-action\n]");

    $result = (new RegistrationWriter($path))
        ->insertBefore('// make:linker', "'order' => OrderLinker::class,", "'order' =>");

    expect($result)->toBe(RegistrationWriter::MISSING_MARKER);

    unlink($path);
});

it('CRLF 的檔案寫進去之後還是 CRLF', function () {
    // 只為了加一行就把整個檔案的換行換掉，會讓 diff 變成整檔重寫
    $path = scratchFile("[\r\n    // make:linker\r\n]");

    (new RegistrationWriter($path))->insertBefore('// make:linker', "'a' => B::class,", "'a' =>");

    expect(file_get_contents($path))->toBe("[\r\n    'a' => B::class,\r\n    // make:linker\r\n]");

    unlink($path);
});

/* LinkerAction ---------------------------------------------------------- */

it('註冊動作時就擋掉打錯的型別', function () {
    /*
     * 少了這一段，打錯的型別會安靜註冊成功，然後每一次呼叫都失敗在
     * 「參數 target 應該是 strig」—— 訊息裡有錯字，但沒有人會想到
     * 問題出在註冊那一行。
     */
    expect(fn () => LinkerAction::define('test.typo', ['target' => 'strig']))
        ->toThrow(InvalidArgumentException::class, 'strig');
});

it('型別後面的問號代表可省略，不算打錯', function () {
    LinkerAction::define('test.optional', ['target' => 'string', 'on' => 'bool?']);

    expect(LinkerAction::has('test.optional'))->toBeTrue();
});

it('defineMany 逐一走同一條驗證', function () {
    expect(fn () => LinkerAction::defineMany([
        'test.good' => ['a' => 'string'],
        'test.bad' => ['b' => 'nope'],
    ]))->toThrow(InvalidArgumentException::class);

    // 壞的那一筆之前的仍然註冊成功 —— 這是啟動期的設定錯誤，不是交易
    expect(LinkerAction::has('test.good'))->toBeTrue();
});

/* 一對一 ---------------------------------------------------------------- */

it('PHP 的動作表與 actions.js 一對一', function () {
    /*
     * 這是 linker:list 在 CI 裡擋的東西，也在這裡測一次：
     *   PHP 有、JS 沒有 → pipeline 跑到那一步才失敗
     *   JS 有、PHP 沒有 → LinkerResponse 組不出來直接丟例外
     */
    preg_match_all(
        "/(?<![\\w.])register\\(\\s*'([^']+)'/",
        (string) file_get_contents(resource_path('js/linker/actions.js')),
        $matches
    );

    $js = array_values(array_unique($matches[1]));

    // 這個測試檔自己註冊的 test.* 不算
    $php = array_values(array_filter(
        array_keys(LinkerAction::all()),
        fn (string $name) => ! str_starts_with($name, 'test.')
    ));

    expect(array_diff($php, $js))->toBe([])
        ->and(array_diff($js, $php))->toBe([]);
});

/* 指令 ------------------------------------------------------------------ */

it('make:linker 的 dry-run 不寫任何檔案', function () {
    $path = app_path('Http/LinkerComponents/ScaffoldProbeLinker.php');

    $this->artisan('make:linker', ['name' => 'ScaffoldProbe', '--dry-run' => true])
        ->assertSuccessful();

    expect(file_exists($path))->toBeFalse();
});

it('make:linker 擋掉不合法的別名', function () {
    $this->artisan('make:linker', ['name' => 'Order', '--alias' => 'Bad-Alias', '--dry-run' => true])
        ->assertFailed();
});

it('make:linker-action 擋掉不合法的動作名與型別', function () {
    $this->artisan('make:linker-action', ['name' => 'noNamespace', '--dry-run' => true])
        ->assertFailed();

    $this->artisan('make:linker-action', [
        'name' => 'ui.spinner',
        'args' => ['target:nope'],
        '--dry-run' => true,
    ])->assertFailed();
});

it('linker:list 在 directive 沒掛上時就先失敗', function () {
    /*
     * 這是實際踩到的：@linker 系列搬到新的 provider 之後容器沒重載，
     * Blade 就把 @linker(...) 原樣輸出。@linker / @renderObject 的參數裡
     * 沒有 =，瀏覽器只會多幾個垃圾屬性，畫面看起來正常但整頁 linker 全死。
     * 所以這一關要擋在最前面。
     */
    // 換一個乾淨的 compiler 進容器 = 沒有任何 custom directive。
    // 每個測試都會拿到全新的 app，所以這個替換不會外洩到別的測試
    $this->app->instance('blade.compiler', new BladeCompiler(
        $this->app['files'],
        $this->app['config']['view.compiled'],
    ));

    $this->artisan('linker:list')->assertFailed();
});

it('linker:list 在兩邊對得起來時成功', function () {
    /*
     * LinkerAction 是靜態的，同一個測試行程共用。上面那幾個測試註冊過
     * test.* —— 那些故意沒有 JS 實作，留著會讓一對一檢查失敗。
     * 洗掉再讓 provider 重新註冊一次真正的那張表。
     */
    LinkerAction::flush();

    (new LinkerServiceProvider($this->app))->boot();

    $this->artisan('linker:list')->assertSuccessful();
});

it('linker:list 在 PHP 有定義但 JS 沒實作時失敗', function () {
    LinkerAction::flush();

    (new LinkerServiceProvider($this->app))->boot();

    // 這一支永遠不會有 JS 實作 —— 正是 CI 要擋下來的形狀
    LinkerAction::define('test.orphan', ['target' => 'string']);

    $this->artisan('linker:list')->assertFailed();
});
