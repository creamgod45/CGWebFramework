<?php

/**
 * 客戶表單改用 FileDrop 之後的接線檢查。
 *
 *   docker exec filament-test-case php scripts/customer-filedrop-check.php
 *
 * 這條路徑橫跨 blade / FormRequest / Controller / JS 四層，
 * 任何一層漏掉都只會表現成「頭像沒存到」，不會有錯誤訊息。
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\CustomerController;
use App\Http\Requests\CustomerRequest;
use App\Models\Customer;
use App\Traits\ClaimsUploadedFiles;
use Illuminate\Support\ViewErrorBag;

$base = dirname(__DIR__);
$failed = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $failed;

    $failed += $ok ? 0 : 1;

    printf("  %s  %-56s %s\n", $ok ? 'OK  ' : 'FAIL', $label, $ok ? '' : $detail);
}

function contents(string $path): string
{
    return file_get_contents(dirname(__DIR__).'/'.$path);
}

/* ---------------------------------------------------------------- */
echo "\n[1] 表單 markup\n\n";

$form = contents('resources/views/partials/customer/form.blade.php');

check("@fileDrop 綁在 avatar_file", str_contains($form, "@fileDrop('avatar_file'"), '欄位名要與 FormRequest 一致');
check("removedField('remove_avatar')", str_contains($form, "removedField('remove_avatar')"), '否則移除現有頭像不會送旗標');
check("guard('strict')", str_contains($form, "guard('strict')"), '上傳中就能送出表單');
check('existing() 載入現有頭像', str_contains($form, '->existing($avatar'), '編輯時看不到目前的頭像');
check('noscript 保留原生上傳', str_contains($form, '<noscript>') && str_contains($form, 'x-forms.input-file'), '無 JS 時完全不能上傳');
check('舊的獨立 checkbox 已移除', substr_count($form, '<x-forms.input-checkbox') === 1, 'noscript 之外還留著就會送出兩個 remove_avatar');

/* ---------------------------------------------------------------- */
echo "\n[2] 驗證規則\n\n";

$rules = (new CustomerRequest)->rules();

check('CustomerRequest 有 avatar_file', isset($rules['avatar_file']), '欄位會被 validated() 丟掉');
check(
    'avatar_file 檢查 file 資料表',
    in_array('exists:file,id', $rules['avatar_file'] ?? [], true),
    '實際：'.json_encode($rules['avatar_file'] ?? null)
);

/* ---------------------------------------------------------------- */
echo "\n[3] Controller\n\n";

$controller = contents('app/Http/Controllers/CustomerController.php');

check(
    'CustomerController 用了 ClaimsUploadedFiles',
    in_array(ClaimsUploadedFiles::class, class_uses_recursive(CustomerController::class), true),
    '沒有 claimUploadedFile() 可用'
);
check('syncAvatar 處理 avatar_file', str_contains($controller, "\$request->filled('avatar_file')"), 'FileDrop 上傳的檔案不會被認領');
check('syncAvatar 呼叫 claimUploadedFile', str_contains($controller, 'claimUploadedFile('), '沒有認領步驟');
check(
    'fill() 排除 avatar_file',
    substr_count($controller, "->except('avatar', 'avatar_file', 'remove_avatar')") === 2,
    'avatar_file 會被當成 customer 欄位寫進去'
);

// Profile 也要走同一套，避免兩邊邏輯漂移
check(
    'ProfileController 共用同一個 trait',
    in_array(ClaimsUploadedFiles::class, class_uses_recursive(App\Http\Controllers\ProfileController::class), true),
    '兩份認領邏輯會各自演化'
);

/* ---------------------------------------------------------------- */
echo "\n[4] 前端 guard\n\n";

check(
    'CGEvent 有 guardSubmit()',
    str_contains(contents('resources/js/Events/Event.js'), 'CGEvent.prototype.guardSubmit'),
    'fetch 送出會完全繞過 FileDrop 的 guard'
);
check('customerSave 呼叫 guardSubmit', str_contains(contents('resources/js/Events/customer.js'), 'this.guardSubmit(form)'), '');
check('fileSave 呼叫 guardSubmit', str_contains(contents('resources/js/Events/file.js'), 'this.guardSubmit(form)'), '');

/* ---------------------------------------------------------------- */
echo "\n[5] 實際渲染\n\n";

// CLI 渲染沒有跑 web middleware，兩件事要自己補：
//   1. session store —— old() 與 FileDropToken 都要
//   2. $errors —— 平常由 ShareErrorsFromSession 共享進 view
$request = app('request');

if (! $request->hasSession()) {
    $request->setLaravelSession(tap(app('session')->driver('array'))->start());
}

view()->share('errors', $request->session()->get('errors') ?: new ViewErrorBag);

// 靜態比對抓不到 blade 語法錯誤或 builder 參數不合法，這裡真的渲染一次
try {
    $customer = Customer::query()->latest('id')->first();

    $html = view('partials.customer.form', ['customer' => $customer])->render();

    check('form 片段渲染成功', true);
    check('輸出含 data-filedrop 容器', str_contains($html, 'data-filedrop'), 'FileDrop 沒有被渲染出來');

    // 直接解析 JS 真正讀到的那份設定。
    // 不用 str_contains 比對網址 —— @json 沒開 JSON_UNESCAPED_SLASHES，
    // URL 在 JSON 裡是 http:\/\/... 的形式，字串比對一定失敗
    preg_match('#<script type="application/json" data-filedrop-config>(.*?)</script>#s', $html, $m);

    $config = json_decode($m[1] ?? '', true);

    check('設定 JSON 解析成功', is_array($config), json_last_error_msg());

    if (is_array($config)) {
        $got = fn (string $key) => var_export($config[$key] ?? null, true);

        check('name 是 avatar_file', ($config['name'] ?? null) === 'avatar_file', '實際：'.$got('name'));
        check('guard 是 strict', ($config['guard'] ?? null) === 'strict', '實際：'.$got('guard'));
        check('removedField 是 remove_avatar', ($config['removedField'] ?? null) === 'remove_avatar', '實際：'.$got('removedField'));
        check('單檔模式', ($config['maxFiles'] ?? null) === 1 && ($config['multiple'] ?? null) === false, '實際：'.$got('maxFiles').' / '.$got('multiple'));
        check('tag 版型關掉改名輸入框', ($config['rename'] ?? null) === false, '實際：'.$got('rename'));

        $avatar = $customer?->avatarUrl();

        if ($avatar) {
            $existing = $config['existing'][0] ?? [];

            check('existing 帶入現有頭像', ($existing['url'] ?? null) === $avatar, '實際：'.var_export($existing['url'] ?? null, true));

            // id 給 null 才會走「只做本地移除」，給了 id 會去刪不存在的 file 資料列
            check('existing 的 id 是 null', array_key_exists('id', $existing) && $existing['id'] === null, '實際：'.var_export($existing['id'] ?? 'missing', true));
        } else {
            printf('  INFO  最新一筆客戶（%s）沒有頭像，跳過 existing() 驗證'."\n", $customer?->name ?? '資料庫沒有客戶');
        }
    }
} catch (Throwable $e) {
    check('form 片段渲染成功', false, get_class($e).': '.$e->getMessage());
}

/* ---------------------------------------------------------------- */
echo "\n", $failed === 0 ? "全部通過。\n" : "有 {$failed} 項未通過。\n";

exit($failed === 0 ? 0 : 1);
