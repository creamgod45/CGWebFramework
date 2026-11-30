# 審查檢查表

Pull request 碰到 Linker、renderBlade 或模板屬性時，逐項打勾。

## Linker 元件

- [ ] 新元件有在 `LinkerServiceProvider` 註冊，別名不與既有的重複
- [ ] 類別層有 `#[RequiresAuth]`（除非真的是匿名功能）
- [ ] 每支 `#[Computable]` 方法都有 `#[Validate]`，只列需要的鍵
- [ ] 收 id 的方法有 `#[Authorize(..., Model::class, arg: '…')]` 或在方法內查 policy
- [ ] 金額、權限、流程步驟由伺服器計算或讀伺服器 state，不採信前端
- [ ] Stateless 的寫入有 transaction / unique / idempotency
- [ ] `#[Computable(cache: true)]` 只用在讀取，資料不因使用者以外的條件而不同
- [ ] 沒有留下 `$this->dd()` / `dump()`
- [ ] `php artisan linker:list --methods` 的輸出符合預期

## 動作

- [ ] 新動作用 `make:linker-action` 產生，PHP 與 JS 兩邊都有
- [ ] 動作不執行任意字串（不接受 JS、HTML、selector 以外的程式片段）
- [ ] `php artisan linker:list` 通過

## renderBlade

- [ ] Controller 用 `CanRenderCallSafely`，`renderCallSafely()` 明挑 params 並驗證
- [ ] 片段沒有 `{!! !!}` 輸出使用者資料
- [ ] 片段沒有含使用者資料的 inline `<script>`
- [ ] 送出的 params 是明挑的，不是 `state.all()`

## 模板

- [ ] 用到 `data-state-*` / renderBlade 的區塊都在 `@renderObject` 裡
- [ ] 允許清單是最小權限（唯讀區塊不給 `state:write`）
- [ ] `@linker` 掛載點在不會被重畫的外層
- [ ] 刪除等不可逆動作有 `data-linker-confirm-danger`
- [ ] `dom.repeat` 的 `data-linker-ref-allow` 只開 `data-*` / `aria-*` 純文字屬性

## 客戶端 state

- [ ] 沒有密碼、token、金額、權限、`File`
- [ ] 存檔成功路徑有 `state.clear`
- [ ] 手寫 `subscribe()` 有收 `off()`

## 部署

- [ ] 多機共用同一把 `APP_KEY` 與同一個 Linker store
- [ ] 正式環境 `APP_DEBUG=false`
