# 回應與動作表

伺服器不送 JS，送的是「呼叫哪一支具名動作」。

## LinkerResponse

```php
// 成功：data 寫進客戶端 state
return $this->ok(['matchCount' => 12]);

// 失敗
return LinkerResponse::validation(['email' => ['已被使用']]);
return LinkerResponse::policy();
return $this->service('庫存服務暫時無法使用');
```

| 建構 | kind |
|---|---|
| `ok($data)` | 成功 |
| `validation($errors)` | 欄位錯誤（`#[Validate]` 失敗也是這個） |
| `policy($message?)` | 沒權限 |
| `service($message)` | 業務上的失敗，訊息給使用者看 |
| `expired()` / `conflict()` | 通常由框架回，不用自己呼叫 |

## Pipeline

```php
return $this->ok()
    ->call('ui.toast', ['level' => 'success', 'message' => '已儲存'])
    ->then('state.clear', ['scope' => 'customerForm'])
    ->then('render.fragment', ['target' => '#list', 'name' => CustomerController::class, 'params' => ['mode' => 'results']]);
```

| 寫法 | 什麼時候跑 |
|---|---|
| `->call()` / `->then()` | 呼叫成功，而且前面的步驟沒失敗 |
| `->catch()` | 呼叫失敗，或前面某一步丟例外 |
| `->always()` | 都跑 |

**整通呼叫失敗時 pipeline 一樣會跑**，只是只剩 `catch` 與 `always`。多步驟表單一次送出時很有用 —— 錯的欄位可能在一個隱藏的步驟裡：

```php
return LinkerResponse::validation($errors)
    ->catch('state.set', ['scope' => 'ticketQuickWizard', 'key' => 'step', 'value' => 2]);
```

失敗時 `data` **不會**寫進客戶端狀態，只有 pipeline 會跑。

## 內建動作

以 `php artisan linker:list` 的輸出為準。

| 動作 | 參數 | 作用 |
|---|---|---|
| `dom.scrollTo` | `target` | 捲動到元素 |
| `dom.class` | `target`, `class`, `on?` | 切換 class |
| `dom.repeat` | `items`, `ref?`, `mode?` | 用參考列渲染列表，見 [dom.repeat](/advanced/table-repeat) |
| `form.focus` | `target` | 聚焦欄位 |
| `form.reset` | `target?` | 重設表單 |
| `state.set` | `scope`, `key`, `value` | 寫客戶端狀態 |
| `state.clear` | `scope` | 清一個命名空間 |
| `render.fragment` | `target`, `name`, `params?`, `fresh?` | 請 renderBlade 重畫一塊 |
| `render.page` | `name`, `params?`, `url?` | 換整頁 |
| `ui.toast` | `level`, `message` | 通知 |
| `ui.confirm` | `message`, `title?`, `label?`, `target?`, `level?`, `destructive?` | 確認框；回 `Promise<boolean>`，pipeline 會等 |

**這份清單就是「伺服器最多能叫瀏覽器做什麼」的完整答案。** 實作在 `resources/js/linker/actions.js`，參數規格在 `LinkerServiceProvider::registerActions()`，兩邊一對一。

## 新增動作

刻意要動兩個檔案 —— 能力清單要小到一個人看得完。指令確保兩邊一次寫對：

```bash
php artisan make:linker-action ui.spinner target:string on:bool?
```

型別：`string` `int` `number` `bool` `array` `mixed`，後面加 `?` 代表可省略。型別在**註冊當下**就檢查，打錯不會安靜通過。

`linker:list` 值得掛進 CI：漏掉 JS 那一邊的症狀是「pipeline 跑到那一步才失敗」。
