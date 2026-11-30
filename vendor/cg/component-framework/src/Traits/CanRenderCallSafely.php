<?php

namespace Cg\ComponentFramework\Traits;

use Illuminate\Contracts\View\View;

/**
 * 讓 Controller 具備「可被 /render-blade 呼叫」的能力。
 *
 * ViewControllerCallableRule 就是靠這個 trait 當白名單，
 * 沒用這個 trait 的 Controller 一律拒絕。
 *
 * 使用者傳來的 params 已經過 array 驗證，但內容仍是不可信輸入，
 * 覆寫時請自行挑出需要的鍵，不要整包丟進查詢或 view。
 */
trait CanRenderCallSafely
{
    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        return view('pages.callSafely', [
            'params' => $params,
            'method' => $method,
        ]);
    }
}
