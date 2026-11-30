# vs Inertia / SPA + API

這是渲染位置完全不同的兩條路：Inertia 與 SPA 把 UI 交給客戶端框架，本框架把 UI 留在 Blade。

## 傳統 SPA + API 要寫什麼

一個「儲存客戶」按鈕：

```
後端：路由 → Controller → FormRequest → JsonResource
前端：API client → 呼叫 → 判斷狀態碼 → 422 畫欄位錯誤 → 403 提示 →
      409 提示重整 → 500 錯誤卡 → 成功後重抓列表 → loading 狀態
```

後半段每個模組都要重寫一次。本框架：

```php
#[Computable]
#[Validate(['name' => 'required|string|max:80', 'email' => 'required|email'])]
public function create(array $args): LinkerResponse
{
    Customer::create($args);

    return $this->ok()
        ->call('ui.toast', ['level' => 'success', 'message' => '已建立'])
        ->then('render.fragment', ['target' => '#list', 'name' => CustomerController::class]);
}
```

```blade
<button type="button" data-linker-call="create" data-linker-args="form">建立</button>
```

## 比較

| | Inertia | SPA + API | 本框架 |
|---|---|---|---|
| 路由 | 伺服器 | 客戶端 + API 路由 | 伺服器；互動不需要新路由 |
| 模板 | React / Vue / Svelte 元件 | 同左 | Blade |
| 資料契約 | 頁面 props | API schema（JSON） | `#[Validate]` 規則 + `data` |
| 錯誤處理 | 驗證錯誤內建 | 自己做 | 固定 kind，前端一份 |
| 打包大小 | 框架 + 所有頁面元件 | 同左 | 三個核心模組 + 用到的元件（如圖表引擎按需載入） |
| 型別共享 | 可接 TS 產生器 | 可接 OpenAPI | 不需要（沒有前端業務程式） |
| 高互動 UI（拖拉、畫布、即時編輯） | 擅長 | 擅長 | 不擅長 |
| 離線 / PWA | 可以 | 擅長 | 不做 |

## 混用

不必二選一。需要高互動的區塊（畫布、拖拉排序）可以是獨立的前端元件，其餘頁面照樣用 Linker：

- 前端元件要呼叫伺服器時，仍然可以打 Linker 端點，拿同一套錯誤形狀。
- 圖表就是這樣做的：`Chart` 元件在前端畫圖，資料用 `source('load')` 走 Linker。見[圖表](/advanced/chart)。

## 什麼時候選 SPA

- 產品本身就是一個高互動應用。
- 需要離線、推播、本機資料。
- 前端團隊與後端團隊分開，API 本來就要給多個客戶端用。
