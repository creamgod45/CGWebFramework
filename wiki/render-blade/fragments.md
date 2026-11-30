# 向伺服器要片段

## 伺服器端：讓 Controller 可被呼叫

只有用了 `CanRenderCallSafely` trait 的 Controller 能被 renderBlade 呼叫 —— trait 本身就是白名單。

```php
use App\Traits\CanRenderCallSafely;

class CustomerController extends Controller
{
    use CanRenderCallSafely;

    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        // params 是不可信輸入：明挑需要的鍵，自己驗
        $mode = in_array($params['mode'] ?? '', ['results', 'detail'], true)
            ? $params['mode']
            : 'results';

        return match ($mode) {
            'detail' => view('partials.customer.detail', [
                'customer' => Customer::findOrFail((int) ($params['id'] ?? 0)),
            ]),
            default => view('partials.customer.results', [
                'customers' => Customer::search($params['keyword'] ?? '')->paginate(),
            ]),
        };
    }
}
```

::: warning params 一律只收純量字串
`params.*` 的驗證只保證是純量、長度 ≤ 2048。業務規則（型別、範圍、權限）由你在 `renderCallSafely()` 裡驗。
:::

## 前端：四種觸發方式

### 1. 點擊觸發：`@renderBlade`

```blade
<a href="{{ route('customer.view', $c) }}"
   @renderBlade(CustomerController::class, 'components', ['id' => $c->id, 'mode' => 'detail'], '#detail')>
    {{ $c->name }}
</a>
```

產出 `data-cg-event="renderBlade"`、`data-render-name`、`data-render-method`、`data-render-target` 與 `data-param-*`。保留 `href`，沒有 JS 時照樣能導頁。

### 2. 載入後自動渲染：`@renderAuto`

```blade
<div id="detail" @renderAuto(CustomerController::class, 'components', ['id' => 3, 'mode' => 'detail'])></div>
```

容器**一定要有 `id`**。適合內容很重、不一定會被看到（tab、摺疊區塊）或需要載入骨架的情況。

### 3. 伺服器就地渲染：`@renderInline`

```blade
<div id="detail">@renderInline(CustomerController::class, ['id' => 3, 'mode' => 'detail'])</div>
```

走同一個 `renderCallSafely()`，但在頁面渲染當下就輸出，省一趟 RTT。注意它輸出的是**內容**，放在標籤之間。

### 4. 從 Linker 回 `render.fragment`

```php
return $this->ok()->call('render.fragment', [
    'target' => '#customer-list-results',
    'name' => CustomerController::class,
    'params' => ['mode' => 'results', 'keyword' => $keyword],
]);
```

這是最常見的用法：業務在 Linker，重畫交給 renderBlade。見[回應與動作表](/linker/actions)。

所有觸發都要在允許 `render` 的 `@renderObject` 裡。

## 插入方式（method）

| method | 行為 |
|---|---|
| `components` | 換掉 target 的 `innerHTML`（預設），支援指紋 |
| `isolated` | 放進 shadow DOM，樣式隔離 |
| `toast` | 每次長出一個新節點（通知） |
| `page` | 換掉整個 body；`document` 沒換，所以客戶端狀態保留 |

## 片段指紋：內容沒變就不送 HTML

`components` 模式下，伺服器回一個不透明的 `fingerprint`。下次請求帶回去，HTML 沒變就只回 `{ unchanged: true }` —— 省位元組，也省一次 DOM 覆蓋（焦點與捲動不會掉）。

- 不省伺服器的渲染：要先算出 HTML 才知道有沒有變。
- 指紋連同 `target|name|method|params` 一起比對，換了篩選條件一定拿到新 HTML。
- 要強制重新跑 `data-state-init`（表單重設、精靈重開），`render.fragment` 帶 `fresh: true`；直接呼叫 `renderBlade` 帶 `force: true`。
- `fresh` **不會清狀態**。要回到空白表單，先 `state.clear` 再 `fresh`。
- 全站關閉：`APP_RENDER_BLADE_FINGERPRINT=false`。

::: tip 含 `@linker` 的片段永遠不會 unchanged
`@linker` 每次渲染都會發新的 instance uuid。掛載點應該放在**不會被重畫的外層**，重畫的是內層。
:::

## 在 CGEvent 裡呼叫

需要先算東西再送時，寫成 `resources/js/Events/` 底下的 CGEvent：

```js
const s = state.scope('customerPanel');

renderBlade({
    name: 'App\\Http\\Controllers\\CustomerController',
    method: 'components',
    target: '#customer-panel',
    params: { keyword: s.get('keyword', ''), sort: s.get('sort', 'id') },
});
```

**明挑**，不要 `s.all()` 整包倒過去 —— 那等於把前端結構洩漏成 API 契約。狀態永遠不會自動進 `FormData`。

## 事件

| 事件 | `detail` |
|---|---|
| `cg:rendered` | 伺服器回傳欄位 + `{ root }`（不含狀態） |
| `cg:state` | `{ key, value, previous }` |
| `cg:error` | 渲染或訂閱者的例外 |
