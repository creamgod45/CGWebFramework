<?php

/*
 * 原 scripts/render-blade-size-check.php、render-blade-double-gzip-check.php。
 *
 * 這兩支原本是「量數字幫忙做決策」的工具；這裡把它們得出的結論寫成斷言：
 *   - 每個 render-blade 片段都渲染得出來
 *   - 傳輸層 gzip 有效
 *   - 應用層先 gzip 再 base64 塞進 JSON（B）不會比傳輸層 gzip（A）小，所以不做
 *
 * 要看完整數字表：REPORT_PAYLOAD_SIZES=1 php artisan test --filter=RenderBladePayloadSize
 */

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\NotifyController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UploadController;
use App\Models\User;
use App\Support\HtmlMinifier;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** RenderBladeController 實際回傳的 JSON 結構。 */
function payloadEnvelope(string $html, array $extra = []): string
{
    return json_encode(array_merge([
        'method' => 'components',
        'name' => CustomerController::class,
        'target' => '#customer-form-host',
        'html' => $html,
        'key' => str_repeat('x', 64),
    ], $extra), JSON_UNESCAPED_UNICODE);
}

it('measures every render-blade fragment and confirms transport gzip beats application-level compression', function () {
    $user = User::factory()->create();
    $customer = regressionCustomer($user);
    $file = regressionFile($user);

    $this->actingAs($user);
    regressionRenderContext();

    $cases = [
        'customer list' => [CustomerController::class, ['mode' => 'list']],
        'customer form（新增）' => [CustomerController::class, ['mode' => 'form']],
        'customer form（編輯）' => [CustomerController::class, ['mode' => 'form', 'id' => $customer->id]],
        'customer detail' => [CustomerController::class, ['mode' => 'detail', 'id' => $customer->id]],
        'customer page' => [CustomerController::class, ['mode' => 'page', 'id' => $customer->id]],
        'file list' => [UploadController::class, ['mode' => 'list']],
        'file page' => [UploadController::class, ['mode' => 'page', 'id' => $file->id]],
        'profile page' => [ProfileController::class, ['mode' => 'page']],
        'notify toast' => [NotifyController::class, ['kind' => 'toast', 'message' => '測試訊息']],
    ];

    $rows = [];
    $total = ['raw' => 0, 'a' => 0, 'b' => 0];

    foreach ($cases as $label => [$class, $params]) {
        $html = app($class)->renderCallSafely(array_map('strval', $params), 'components')->render();

        expect($html)->not->toBeEmpty("{$label} 沒有輸出");

        $json = payloadEnvelope($html);
        $a = strlen(gzencode($json, 5));                                                     // 現況：nginx gzip
        $b = strlen(gzencode(payloadEnvelope('', ['html' => null, 'html_gz' => base64_encode(gzencode($html, 6))]), 5)); // 應用層再壓
        $minified = strlen(gzencode(HtmlMinifier::compress($html), 6));

        $rows[] = sprintf('%-22s %9s %9s %9s %11s', $label, number_format(strlen($html)), number_format($a), number_format($b), number_format($minified));
        $total['raw'] += strlen($json);
        $total['a'] += $a;
        $total['b'] += $b;
    }

    if (env('REPORT_PAYLOAD_SIZES')) {
        fwrite(STDOUT, "\n".sprintf('%-22s %9s %9s %9s %11s', '片段', '原始 HTML', 'A gzip', 'B 應用層', 'minify+gzip')."\n".implode("\n", $rows)."\n");
    }

    expect($total['a'])->toBeLessThan($total['raw'])
        // B 沒有明顯小於 A 就是純虧：多花 PHP CPU、除錯看不到內容
        ->and($total['b'])->toBeGreaterThanOrEqual((int) floor($total['a'] * 0.95));
});
