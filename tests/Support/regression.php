<?php

/*
 * 回歸測試共用工具（原 scripts/*-check.php 轉成 Pest 時抽出來的）。
 * 原腳本依賴資料庫裡「剛好有」的資料；測試一律自己建，RefreshDatabase 收尾。
 */

use App\Models\Customer;
use App\Models\File;
use App\Models\User;
use Illuminate\Support\ViewErrorBag;

/** CLI／測試直接渲染 view 時，補上 web middleware 平常會給的 session 與 $errors。 */
function regressionRenderContext(): void
{
    $request = app('request');

    if (! $request->hasSession()) {
        $request->setLaravelSession(tap(app('session')->driver('array'))->start());
    }

    view()->share('errors', $request->session()->get('errors') ?: new ViewErrorBag);
}

function regressionCustomer(User $user, array $attributes = []): Customer
{
    $customer = new Customer(array_merge([
        'name' => '測試客戶 '.uniqid(),
        'email' => 'customer-'.uniqid().'@example.com',
        'phone' => '0900000000',
    ], $attributes));
    $customer->user_id = $user->id;
    $customer->save();

    return $customer;
}

function regressionFile(User $user, array $attributes = []): File
{
    $file = new File;
    $file->forceFill(array_merge([
        'type' => 'document',
        'disk' => 'public',
        'path' => 'filedrop/files/'.uniqid().'.pdf',
        'filename' => uniqid().'.pdf',
        'extension' => 'pdf',
        'store_name' => uniqid().'.pdf',
        'original_name' => '測試附件.pdf',
        'size' => '1024',
        'mime_type' => 'application/pdf',
        'user_id' => $user->id,
    ], $attributes))->save();

    return $file;
}

/** 讀專案內檔案（靜態接線檢查用）。 */
function regressionSource(string $path): string
{
    return file_get_contents(base_path($path));
}

/**
 * 不同時落在 @linker 掛載點（data-linker）與 @renderObject 物件（data-render-blade-object）
 * 裡的觸發數量。前端會在 console 噴「不在任何 data-render-blade-object 裡面」。
 */
function regressionOrphanLinkerTriggers(string $html, string $query = '//*[@data-linker-call or @data-linker-bind]'): int
{
    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>');
    libxml_clear_errors();

    $orphans = 0;

    foreach ((new DOMXPath($dom))->query($query) as $node) {
        $object = false;
        $mount = false;

        for ($parent = $node; $parent instanceof DOMElement; $parent = $parent->parentNode) {
            $object = $object || $parent->hasAttribute('data-render-blade-object');
            $mount = $mount || $parent->hasAttribute('data-linker');
        }

        $orphans += ($object && $mount) ? 0 : 1;
    }

    return $orphans;
}
