# 屬性速查表

## Blade directive

| Directive | 放哪 | 作用 |
|---|---|---|
| `@renderObject('名稱', [...])` | 開始標籤內 | 授權邊界 + 命名空間（`render` / `state:read` / `state:write`） |
| `@renderBlade(Controller::class, 'components', [...], '#target')` | 開始標籤內 | 點擊觸發渲染 |
| `@renderAuto(Controller::class, 'components', [...])` | 開始標籤內（需 `id`） | 載入後自動渲染 |
| `@renderInline(Controller::class, [...])` | 標籤之間 | 伺服器就地渲染 |
| `@cgEvent('name', [...])` | 開始標籤內 | 綁 CGEvent |
| `@linker('alias')` | 開始標籤內 | Linker 掛載點 |
| `@linkerBind([...])` | 開始標籤內 | 一個元素多組 Linker 觸發 |
| `@linkerRefSeed('ref', $seed)` | 掛載點裡 | `dom.repeat` 的初始資料 |

## 客戶端狀態 `data-state-*`

| 屬性 | 權限 | 例 |
|---|---|---|
| `data-state-init` | write | `"open=false tab=list"` |
| `data-state-bind` | write | `"keyword"` |
| `data-state-set` | write | `"tab=chart"` |
| `data-state-toggle` | write | `"open"` |
| `data-state-text` | read | `"matchCount"` / `"@cartCount"` |
| `data-state-show` | read | `"open"` / `"!open"` |
| `data-state-class` | read | `"open:is-open"` |
| `data-state-is` | read | `"step=2"` |
| `data-state-is-class` | read | `"step=2:is-current; step>2:is-done"` |

## renderBlade `data-render-*`

| 屬性 | 作用 |
|---|---|
| `data-cg-event="renderBlade"` | 觸發 |
| `data-render-name` | Controller 類別（需 `CanRenderCallSafely`） |
| `data-render-method` | `components` / `isolated` / `toast` / `page` |
| `data-render-target` | 插入位置選擇器 |
| `data-param-*` | 送出的 params |

## Linker `data-linker-*`

| 屬性 | 作用 |
|---|---|
| `data-linker-call` | 方法名 |
| `data-linker-args` | `'{"id":3}'` / `form` / `keyword,tab` |
| `data-linker-value` | 元素自己的值併進這個 key |
| `data-linker-extra` | 固定值，最後併上 |
| `data-linker-on` | 觸發事件 |
| `data-linker-debounce` | 毫秒 |
| `data-linker-confirm` / `-danger` / `-title` / `-label` / `-target` | 二次確認 |
| `data-linker-refresh-on-reconnect` | 恢復連線時重抓 |
| `data-linker-ref-dom` / `-empty` / `-meta` / `-allow` | `dom.repeat` 參考結構 |

## PHP 屬性

| 屬性 | 位置 | 作用 |
|---|---|---|
| `#[Computable(cache: false, seconds: 300)]` | 方法 | 暴露給前端 |
| `#[Validate([...])]` | 方法 | 參數規則；沒寫就收不到參數 |
| `#[RequiresAuth]` | 類別 / 方法 | 要登入 |
| `#[RequiresVerified]` | 類別 / 方法 | 要驗證信箱 |
| `#[Authorize('ability', Model::class, arg: 'id')]` | 類別 / 方法 | Gate / policy |

## LinkerComponent

| API | 作用 |
|---|---|
| `public static string $alias` | 前端用的名字 |
| `mode(): LinkerMode` | `Stateful`（預設）/ `Stateless` |
| `mount(array $params)` | 建立實例時 |
| `get()` / `set()` / `forget()` | 伺服器端狀態 |
| `ok($data)` / `service($msg)` | 回應 |
| `LinkerResponse::validation()` / `policy()` | 失敗回應 |
| `->call()` / `->then()` / `->catch()` / `->always()` | pipeline |
| `allowsRefererUrls()` | 限制來源頁 |
| `dump()` / `dd()` | 除錯 |

## 事件

| 事件 | `detail` |
|---|---|
| `cg:state` | `{ key, value, previous }` |
| `cg:rendered` | `{ root, … }` |
| `cg:error` | 例外 |

## 指令

```bash
php artisan make:linker Order --dry-run
php artisan make:linker-action ui.spinner target:string on:bool?
php artisan linker:list --methods
php artisan linker:list --health
```
