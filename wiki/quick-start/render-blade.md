# 第一個 renderBlade 區塊

目標：一個可展開的區塊，按「重新整理」整段換掉 HTML，展開狀態依然保留。全程不寫 JS。

## 1. 讓 Controller 能被呼叫

```php
namespace App\Http\Controllers;

use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;

class HelloController extends Controller
{
    use CanRenderCallSafely;

    public function index(): View
    {
        return view('pages.hello');
    }

    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        return view('partials.hello-box', ['renderedAt' => now()->format('H:i:s')]);
    }
}
```

`CanRenderCallSafely` 就是白名單：沒用這個 trait 的 Controller，renderBlade 一律拒絕。

## 2. 片段

`resources/views/partials/hello-box.blade.php`：

```blade
<p>伺服器渲染時間：{{ $renderedAt }}</p>

<button type="button" data-state-toggle="open">展開 / 收合</button>

<div data-state-show="open">
    這段的展開狀態住在客戶端 state，不在 DOM 裡。
</div>
```

## 3. 頁面

`resources/views/pages/hello.blade.php`：

```blade
<section @renderObject('helloBox', ['render', 'state:read', 'state:write'])
         data-state-init="open=false">

    <div id="hello-box">
        @include('partials.hello-box', ['renderedAt' => now()->format('H:i:s')])
    </div>

    <button type="button"
            @renderBlade(\App\Http\Controllers\HelloController::class, 'components', [], '#hello-box')>
        重新整理
    </button>
</section>
```

- `@renderObject` 宣告這塊可以 `render`、讀寫 state，名稱 `helloBox` 是命名空間。
- `data-state-init` 只在 key 不存在時寫入，重畫不會蓋掉使用者的操作。
- `@renderBlade` 產出 `data-cg-event="renderBlade"` 與目標選擇器。

## 4. 試試看

1. 按「展開」→ 內容出現。
2. 按「重新整理」→ 時間變了（HTML 被整段換掉），內容**仍然展開**。
3. Console 貼上：

```js
document.addEventListener('cg:state', e => console.log(e.detail.key, '→', e.detail.value));
```

每次切換都會印出 `helloBox:open → true/false`。

## 為什麼會這樣

```mermaid
sequenceDiagram
    participant U as 使用者
    participant ST as state（helloBox:open）
    participant DOM as #hello-box
    participant SV as HelloController

    U->>ST: 點「展開」→ open = true
    ST-->>DOM: data-state-show 顯示
    U->>SV: 點「重新整理」
    SV-->>DOM: 新 HTML（整段換掉）
    DOM->>ST: 重新綁定，讀 open
    ST-->>DOM: true → 依然顯示
```

下一步：[實作教學](/tutorials/)，或深入 [renderBlade 概念](/render-blade/)。
