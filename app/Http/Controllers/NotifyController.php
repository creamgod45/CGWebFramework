<?php

namespace App\Http\Controllers;

use App\Support\Notify;
use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;

/**
 * 讓 toast / callout 也能走 render-blade 由伺服器渲染。
 *
 * markup 與 inline @include 共用 partials/notify/notification.blade.php，
 * 不會出現兩套樣式各自漂移的情況。
 */
class NotifyController extends Controller
{
    use CanRenderCallSafely;

    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        $kind = ($params['kind'] ?? 'toast') === 'callout' ? 'callout' : 'toast';

        // actions 以 JSON 字串傳進來（render-blade 的 params 只收純量）
        $actions = json_decode($params['actions'] ?? '[]', true);

        $payload = Notify::{$kind}($params['message'] ?? '', [
            // 沿用前端傳來的 id，前端才對得上自己的 pending map
            'id' => $params['id'] ?? null,
            'type' => $params['type'] ?? 'info',
            'title' => $params['title'] ?? null,
            'timeout' => (int) ($params['timeout'] ?? 0),
            'delay' => (int) ($params['delay'] ?? 0),
            'dismissible' => (bool) ($params['dismissible'] ?? true),
            'actions' => is_array($actions) ? $actions : [],
        ]);

        return view('partials.notify.notification', ['payload' => $payload]);
    }
}
