<?php

/*
 * 原 scripts/customer-filedrop-check.php。
 *
 * 客戶頭像上傳橫跨 blade／FormRequest／Controller／JS 四層，任何一層漏掉都只會表現成
 * 「頭像沒存到」，不會有錯誤訊息。
 */

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ProfileController;
use App\Http\Requests\CustomerRequest;
use App\Models\User;
use App\Traits\ClaimsUploadedFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('wires the form markup to the avatar_file field', function () {
    $form = regressionSource('resources/views/partials/customer/form.blade.php');

    expect($form)
        ->toContain("@fileDrop('avatar_file'")
        ->toContain("removedField('remove_avatar')")
        ->toContain("guard('strict')")
        ->toContain('->existing($avatar')
        ->toContain('<noscript>')
        ->toContain('x-forms.input-file')
        // noscript 之外還留著舊 checkbox 就會送出兩個 remove_avatar
        ->and(substr_count($form, '<x-forms.input-checkbox'))->toBe(1);
});

it('validates avatar_file against the file table', function () {
    $rules = (new CustomerRequest)->rules();

    expect($rules)->toHaveKey('avatar_file')
        ->and($rules['avatar_file'])->toContain('exists:file,id');
});

it('claims uploaded files in both customer and profile controllers', function () {
    $controller = regressionSource('app/Http/Controllers/CustomerController.php');

    expect(class_uses_recursive(CustomerController::class))->toContain(ClaimsUploadedFiles::class)
        ->and(class_uses_recursive(ProfileController::class))->toContain(ClaimsUploadedFiles::class)
        ->and($controller)->toContain("\$request->filled('avatar_file')")
        ->toContain('claimUploadedFile(')
        ->and(substr_count($controller, "->except('avatar', 'avatar_file', 'remove_avatar')"))->toBe(2);
});

it('guards submissions on the frontend while uploads are pending', function () {
    // 客戶表單已改走 CustomerLinker：linker.js 對 data-linker-args="form" 先派可取消的 submit，
    // FileDrop 的 guard 才有機會擋下（規則從 CGEvent.guardSubmit() 搬過去，不是重寫）
    expect(regressionSource('resources/views/partials/customer/form.blade.php'))->toContain('data-linker-args="form"')
        ->and(regressionSource('resources/js/linker.js'))->toContain("form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))")
        // 檔案頁仍走 CGEvent
        ->and(regressionSource('resources/js/Events/Event.js'))->toContain('CGEvent.prototype.guardSubmit')
        ->and(regressionSource('resources/js/Events/file.js'))->toContain('this.guardSubmit(form)');
});

it('renders the FileDrop config the JavaScript actually reads', function () {
    $user = User::factory()->create();
    $customer = regressionCustomer($user, ['avatar' => 'avatars/test.png']);

    $this->actingAs($user);
    regressionRenderContext();

    $html = view('partials.customer.form', ['customer' => $customer])->render();

    // 不用 str_contains 比網址：@json 沒開 JSON_UNESCAPED_SLASHES，網址是 http:\/\/… 的形式
    preg_match('#<script type="application/json" data-filedrop-config>(.*?)</script>#s', $html, $match);
    $config = json_decode($match[1] ?? '', true);

    expect($html)->toContain('data-filedrop')
        ->and($config)->toBeArray()
        ->and($config)->toMatchArray([
            'name' => 'avatar_file',
            'guard' => 'strict',
            'removedField' => 'remove_avatar',
            'maxFiles' => 1,
            'multiple' => false,
            'rename' => false,
        ])
        ->and($config['existing'][0]['url'] ?? null)->toBe($customer->avatarUrl())
        // id 給 null 才會走「只做本地移除」，給了 id 會去刪不存在的 file 資料列
        ->and($config['existing'][0])->toHaveKey('id')
        ->and($config['existing'][0]['id'])->toBeNull();
});
