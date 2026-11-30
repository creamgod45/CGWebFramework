# 存取控制

## 三個屬性

都可以標在類別上，也可以標在單一方法上。

| 屬性 | 檢查 | 失敗 |
|---|---|---|
| `#[RequiresAuth]` | `Auth::check()` | `policy`：請先登入 |
| `#[RequiresVerified]` | 已登入且信箱已驗證 | `policy`：未驗證 |
| `#[Authorize('ability', Model::class?, arg: 'id')]` | Gate / policy，可重複標 | `policy` |

```php
#[RequiresAuth]                          // 整個元件：每一支都要登入
#[Authorize('manage-inventory')]         // 整個元件：每一支都要過這個 Gate
class WarehouseLinker extends LinkerComponent
{
    #[Computable]
    #[RequiresVerified]                  // 這一支再加：信箱要驗證
    #[Authorize('adjust', WarehouseStock::class, arg: 'stock')]
    public function adjust(array $args): LinkerResponse { … }
}
```

`arg: 'stock'` 代表從參數 `stock` 取 id、載入 `WarehouseStock`，交給 policy 的 `adjust()`。

## 規則

- **只能疊加、不能放寬。** 方法只能再加條件；新方法忘了標，結果是跟其他方法一樣嚴格，不是變成漏洞。
- **父類別的規則會繼承。**
- **固定順序：登入 → 信箱 → 權限 → 參數驗證。** 沒權限的人看不到 `#[Validate]` 的欄位規則。
- Stateful 與 Stateless 走同一個 `dispatch()`；`#[Computable(cache: true)]` 也是先過檢查才讀快取。

::: warning 路由上的 middleware 不算數
Linker 的端點由所有元件共用。頁面路由的 `auth`、`can:…` 只作用在頁面請求 —— Linker 呼叫的權限要在元件上宣告。
:::

## 限制從哪幾頁被呼叫

```php
public function allowsRefererUrls(): array
{
    return ['ticket.index', 'ticket.view'];   // 或 ['/ticket/*']
}
```

斜線開頭比路徑（可用萬用字元），其餘比路由名稱。空陣列 = 不設限。要完全自訂就覆寫 `allowsRefererUrlHandler(?string $referer): bool`。

**這不是授權機制。** 它擋得住「別的網站嵌你的端點」，但 curl 想寫什麼就寫什麼。當成縮小暴露面用。

## 稽核

```bash
php artisan linker:list --methods
```

列出每個元件的 `#[Computable]` 方法、收哪些參數、實際生效的存取規則（類別 + 方法合併後）。想知道「前端最多能叫伺服器做什麼」，看這份輸出就夠了。
