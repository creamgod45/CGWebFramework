# Action 控管

伺服器不送 JS，送的是 `{ fn: 'dom.scrollTo', args: {...} }`，瀏覽器查表執行。這張表就是**「伺服器最多能叫瀏覽器做什麼」的完整答案**，所以要像管權限一樣管它。

## 兩張表，一對一

| 一側 | 位置 | 內容 |
|---|---|---|
| PHP | `LinkerServiceProvider::registerActions()` | 動作名 + 參數規格 |
| JS | `resources/js/linker/actions.js` | 動作名 + 實作 |

```php
LinkerAction::defineMany([
    'dom.scrollTo'    => ['target' => 'string'],
    'dom.class'       => ['target' => 'string', 'class' => 'string', 'on' => 'bool?'],
    'state.set'       => ['scope' => 'string', 'key' => 'string', 'value' => 'mixed'],
    'render.fragment' => ['target' => 'string', 'name' => 'string', 'params' => 'array?', 'fresh' => 'bool?'],
    'ui.toast'        => ['level' => 'string', 'message' => 'string'],
    // make:linker-action
]);
```

```js
// 示意：實際實作見 actions.js
register('dom.scrollTo', (args) => {
    document.querySelector(args.target)?.scrollIntoView({ behavior: 'smooth' });
});
```

## 三道檢查

```mermaid
flowchart LR
    A["define()<br/>註冊當下"] -->|"型別打錯就丟例外<br/>（strig ≠ string）"| B["->call() / ->then()<br/>組回應當下"]
    B -->|"動作未註冊、缺參數、<br/>多參數、型別不符 → 例外"| C["瀏覽器執行當下"]
    C -->|"JS 沒有這支 → 警告<br/>並視為失敗，跳到 catch"| D[完成]
```

1. **註冊時**：參數型別只能是 `string` `int` `number` `bool` `array` `mixed`（加 `?` 代表可省略）。
2. **組回應時**：`->call('ui.toats', …)` 在 PHP 就丟 `InvalidArgumentException` —— 打錯字在開發期炸掉，不會等到使用者的 console。
3. **執行時**：JS 沒有這支動作 → console 警告，pipeline 視為失敗，接下來只跑 `catch` / `always`。

再加上 CI 的第四道：

```bash
php artisan linker:list
```

列出兩張表並檢查一對一。

## 新增一支動作

```bash
php artisan make:linker-action ui.spinner target:string on:bool? --dry-run
```

```bash
php artisan make:linker-action ui.spinner target:string on:bool?
```

同時寫兩邊：PHP 的規格插在 `// make:linker-action` 標記上方，JS 產生實作骨架。標記被刪掉的話，指令會印出該貼的那一行讓你自己貼。

實作 JS：

```js
register('ui.spinner', (args) => {
    const el = document.querySelector(args.target);
    if (!el) return;
    el.toggleAttribute('aria-busy', args.on ?? true);
});
```

使用：

```php
return $this->ok()->call('ui.spinner', ['target' => '#report', 'on' => false]);
```

## 設計一支好動作的規則

| 規則 | 理由 |
|---|---|
| **參數是資料，不是程式** | 不接受 JS 字串、HTML 字串、函式名。`target` 只當 selector 用 |
| **小而通用** | `dom.class` 比 `ui.highlightInvoiceRow` 好；清單要小到一個人看得完 |
| **寫入 DOM 用 `textContent` / `setAttribute`** | 參數來自伺服器，但一律當資料處理 |
| **可能失敗就丟例外** | 丟例外 → pipeline 跳到 `catch`；靜默略過會讓除錯變難 |
| **非同步就回 Promise** | pipeline 會 `await`，下一步等它完成 |
| **不要新增 `eval` 類動作** | 一旦有了，整張表的意義就消失 |

## 動作能拿到什麼

動作函式簽章是 `(args, context)`：

| `context` | 內容 |
|---|---|
| `element` | 觸發這次呼叫的元素 |
| `host` | `@linker` 掛載點 |
| `callLinker(method, args)` | 在同一個掛載點上再呼叫一支方法（已持有佇列，直接執行） |

## 限制

- 一個 pipeline 最多 **20 步**，超過的只跑前 20 步並警告。
- 動作名不存在 = 失敗，不會猜。
- 動作 JS 是 bundle 內部程式碼，要改要重新 build —— 這正是「伺服器無法臨時新增能力」的保證。

## 審查

新增或修改動作的 PR，至少確認：

- [ ] 兩邊都有，`linker:list` 通過
- [ ] 參數裡沒有可以被當成程式碼執行的東西
- [ ] 寫入 DOM 的路徑不經過 `innerHTML`
- [ ] 真的無法用既有動作組合出來
