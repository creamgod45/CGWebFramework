<?php

namespace Cg\ComponentFramework\Rules;

use Cg\ComponentFramework\Http\Controllers\RenderBladeController;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Log;

/**
 * render-blade 的一次性 token。
 *
 * 失敗幾乎都是這三種原因，訊息要能區分 ——
 * 原本只回「failed validation render」，查起來完全沒線索：
 *
 *   1. 同一個 token 送了兩次（已被消耗）
 *   2. 這個分頁的 token 被淘汰了（池子只留最近 POOL 個）
 *   3. session 過期或重生（登入 / 登出會換 session id）
 */
class ValidatorRenderBladeCSRF implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (filled($value) && RenderBladeController::validateValue($value)) {
            return;
        }

        // 只記前 8 個字元 —— 完整 token 進 log 等於把憑證寫進檔案
        Log::warning('renderBlade: token 驗證失敗', [
            'given' => is_string($value) ? substr($value, 0, 8).'…' : gettype($value),
        ]);

        $fail('render token 無效或已使用，請重新載入頁面。');
    }
}
