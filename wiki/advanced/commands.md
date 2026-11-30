# 指令操作

都不做自動掃描 —— 元件表與動作表還是手上那兩張，指令只負責**寫對**。所有 `make:` 指令都吃 `--dry-run`，先看它會寫什麼。

## 一覽

| 指令 | 做什麼 |
|---|---|
| `make:linker` | 建 Linker 元件 + 把別名寫進 `LinkerServiceProvider` |
| `make:linker-action` | 同時寫 PHP 參數規格與 `actions.js` 骨架 |
| `linker:list` | 列出元件、模式、兩張動作表，檢查 PHP ↔ JS 一對一 |
| `make:component` | 建 CG Component（類別 + view），並註冊進 Catalog |

## make:linker

```bash
php artisan make:linker Order --dry-run
```

```bash
php artisan make:linker Order --alias=orders
```

| 參數 / 選項 | 說明 |
|---|---|
| `name` | `Order` 或 `OrderLinker` 都可以 |
| `--alias=` | 前端用的別名，預設是名稱的 camelCase |
| `--force` | 覆蓋已存在的檔案 |
| `--dry-run` | 只印出會做什麼 |

產生 `app/Http/LinkerComponents/OrderLinker.php`，並在 `registerComponents()` 的標記上方插入一行：

```php
LinkerRegistry::registerMany([
    'customer' => CustomerLinker::class,
    'orders' => OrderLinker::class,
    // make:linker          ← 新的一行插在這裡上面
]);
```

**標記被刪掉的話指令不會猜位置**，它會把該貼的那一行印出來讓你自己貼。檔案被改過時，寧可多一步手動，也不要寫到錯的地方。

## make:linker-action

```bash
php artisan make:linker-action ui.spinner target:string on:bool?
```

| 參數 | 說明 |
|---|---|
| `name` | `namespace.action` 形式 |
| `args*` | `key:type`，型別 `string` `int` `number` `bool` `array` `mixed`，加 `?` 代表可省略 |
| `--dry-run` | 只印出會做什麼 |

細節與設計規則見 [Action 控管](./actions)。

## linker:list

```bash
php artisan linker:list
```

```bash
php artisan linker:list --methods
```

```bash
php artisan linker:list --health
```

| 選項 | 說明 |
|---|---|
| （無） | 元件、模式、動作；檢查 PHP ↔ JS 一對一。不建立元件、不碰 cache 與網路 |
| `--methods` | 每個元件的 `#[Computable]` 方法、收哪些參數、合併後的存取規則（`@auth` / `@verified` / `@ability`） |
| `--health` | lifetime、Stateless 路由、本機 cache 的讀寫與鎖；隔離 key，結束即清理，不 flush |
| `--allow-network-cache` | 允許 `--health` 連線檢查 Redis 等網路 store |
| `--health-user=42` | 用既有使用者 id 驗證 Stateless 簽章產生（不建立使用者、不輸出 URL） |

`linker:list` 不實例化元件，所以覆寫了 `allowsRefererUrlHandler()` 的元件會標「執行期自訂」。

**掛進 CI**：漏掉 JS 那一邊的症狀是「pipeline 跑到那一步才失敗」，那時已經離開發很遠了。

## make:component

```bash
php artisan make:component MetricCard --type=component --dry-run
```

| 選項 | 說明 |
|---|---|
| `--type=` | `component`、`field` 或 `action` |
| `--id=` | Catalog 穩定 id，預設 kebab-case 類別名 |
| `--label=` / `--category=` | Catalog 顯示名稱與分類 |
| `--force` | 覆蓋既有類別與 view |
| `--no-register` | 只建檔案，不改 `BuiltinComponents` |

## 其他常用

```bash
php artisan route:list --name=renderBlade
```

```bash
php artisan test tests/Feature/Regression
```

```bash
npm run test:js
```

## dump() / dd()

Linker 方法裡可以直接 dump，內容跟著 JSON 回來，在頁面右下角顯示成 Laravel 的除錯框（含檔案:行號），console 也會印一份：

```php
#[Computable]
public function create(array $args): LinkerResponse
{
    $this->dump($args);                     // 可以接著鏈
    $this->dump(total: $total);             // 具名參數變成標籤
    dump($something);                       // 全域 dump() 也會被收走，不會弄壞 JSON

    $this->dd($args);                       // 中斷這次呼叫，回 kind=debug
}
```

- `dd()` 不存狀態、不推進 rev。
- 能用 `$this->dd()` 就用它 —— 它走正常收尾路徑。
- 每次回應最多 50 筆。
- 只在 `APP_DEBUG=true` 送出內容；正式環境照樣攔截但丟掉內容。

## 觀察事件

```js
document.addEventListener('cg:state',    e => console.log('state', e.detail.key, '→', e.detail.value));
document.addEventListener('cg:rendered', e => console.log('rendered', e.detail.root));
```

「畫面不對」只會是三種原因之一：key 沒寫進去、綁定沒生效（console 有紅字）、或伺服器回的片段本來就不對。

## 症狀對照

| 症狀 | 先看 |
|---|---|
| 按了沒反應 | console 有沒有「不在任何 @linker 掛載點裡面」 |
| 一直回 `expired` | idle / 上限已到、CSRF 過期、或換過使用者；重新整理 |
| 一直回 `conflict` | 有呼叫帶舊 rev |
| 回 `policy` 但應該有權限 | 忘了標 `#[Computable]`，或 `#[Authorize]` 的 `arg` 名字不對 |
| 動作沒執行 | 名字沒註冊 —— console 會說 |
| `state:write 被拒絕` | 觸發元素不在允許 `state:write` 的 `@renderObject` 裡 |
| `data-linker-args="form"` 按了沒送出 | form 上有 `onsubmit="return false"` 或其他會 `preventDefault()` 的 submit handler |
