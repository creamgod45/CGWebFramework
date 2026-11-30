# Linker 概觀

用 PHP 寫互動。前端不寫業務邏輯，也不寫錯誤處理。

## 問題

一個「儲存客戶」的按鈕，傳統寫法要動幾個地方？

```
路由 → Controller → FormRequest → JsonResource
  ↓
前端：組請求、送出、判斷 HTTP 狀態、422 拆 errors 畫到欄位、
      403 顯示沒權限、409 提示重整、500 顯示錯誤卡、成功後重載列表
```

後面那七件事**每個模組都要重寫一次**，而且每個人寫得都不太一樣。真正的業務只有「存一筆客戶」。

Linker 把這一層收掉：**PHP 寫業務，前端只有一個統一的收信人（`linker.js`）。**

## 一次呼叫長什麼樣

```mermaid
sequenceDiagram
    autonumber
    participant DOM as 模板屬性
    participant LJ as linker.js
    participant EP as /{prefix}/linker
    participant LC as LinkerComponent
    participant ACT as 動作表

    DOM->>LJ: data-linker-call="search" + args
    LJ->>EP: JSON { alias, uuid, rev, method, args }
    EP->>LC: 登入 → 權限 → #[Validate] → 方法
    LC-->>EP: LinkerResponse
    EP-->>LJ: { ok, data, pipeline }
    LJ->>DOM: data 寫進客戶端 state（data-state-* 自己上畫）
    LJ->>ACT: 依序執行 pipeline（render.fragment、ui.toast…）
```

## 它保證什麼

| 保證 | 怎麼做到 |
|---|---|
| 前端只能呼叫你允許的方法 | 只有 `#[Computable]` 方法存在；別名要手動註冊 |
| 前端改不到伺服器狀態 | Stateful 狀態留在 Cache，前端只有 uuid + rev |
| 參數經過驗證 | `#[Validate]` 沒寫就收不到參數 |
| 伺服器不能叫瀏覽器跑任意 JS | 只有具名動作表，沒有 eval |
| 錯誤處理只寫一次 | 失敗形狀固定，`linker.js` 統一處理 |

## 為什麼不是 Livewire

| | Livewire | Linker |
|---|---|---|
| 狀態 | 隨每次請求往返（snapshot + HMAC） | **只在伺服器**，前端拿 uuid |
| 暴露面 | 所有 public 方法與屬性 | **只有 `#[Computable]`** |
| 回傳 | HTML diff | 資料 + 具名動作 |
| 伺服器叫瀏覽器 | `$this->js()`（等同 eval） | 具名動作表 |

代價：Stateful 模式下伺服器要存狀態（Cache，TTL 30 分鐘），水平擴充要共用 Redis。

## 什麼**不**該走 Linker

| 情況 | 用什麼 |
|---|---|
| 檔案**位元組** | FileDrop（完成後的 file id 可以走 Linker） |
| 要回一大塊 HTML | renderBlade（Linker 回 `render.fragment` 請它做） |
| 純前端的顯示切換 | `data-state-toggle` |
| 需要 SEO 或無 JS 可用 | 一般路由 + 表單 POST |

**漸進增強**：送出鈕保留 `type="submit"`、`<form action>` 也留著。沒有 JS 走原路由，有 JS 時 Linker 接手。

下一步：[模板屬性](./attributes)。實際動手做一個元件見[第一個元件](/quick-start/first-component)。
