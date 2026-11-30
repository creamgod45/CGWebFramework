# 模板屬性

所有觸發元素都必須在某個 `@linker('alias')` 掛載點裡面。

## 屬性一覽

| 屬性 | 作用 |
|---|---|
| `@linker('alias')` | 掛載點 |
| `data-linker-call="method"` | 呼叫哪一支 `#[Computable]` 方法 |
| `data-linker-args='{"id":3}'` | 參數：JSON 字面值 |
| `data-linker-args="form"` | 參數：最近的 `<form>` 全部欄位（不含檔案位元組），`name[]` 收成陣列 |
| `data-linker-args="keyword,tab"` | 參數：具名，先找同名欄位再找客戶端狀態 |
| `data-linker-value="user"` | 把**這個元素自己的值**併進參數的這個 key |
| `data-linker-extra='{"id":12}'` | 固定值，最後併上去，不會被同名欄位蓋掉 |
| `data-linker-on="input"` | 觸發事件。預設按鈕 `click`、表單元素 `change`；逗號分隔可多個 |
| `data-linker-debounce="400"` | 節流（毫秒） |
| `data-linker-confirm="確定？"` | 送出前二次確認 |
| `data-linker-confirm-danger` | 破壞性：danger 樣式 + 要按兩次 |
| `data-linker-confirm-title` / `-label` | callout 標題與確認鈕文字 |
| `data-linker-confirm-target="#host"` | callout 插在哪個容器 |
| `data-linker-refresh-on-reconnect` | 恢復連線時重抓（只給讀取） |

## 參數怎麼組

```blade
{{-- 1. 固定 JSON --}}
<button data-linker-call="show" data-linker-args='{"page":2}'>第 2 頁</button>

{{-- 2. 整張表單 --}}
<button type="button" data-linker-call="save" data-linker-args="form">儲存</button>

{{-- 3. 具名欄位 --}}
<input name="keyword" data-linker-call="search" data-linker-on="input"
       data-linker-debounce="400" data-linker-args="keyword">

{{-- 4. 幾個欄位 + 伺服器已知的 id --}}
<button data-linker-call="update" data-linker-args="form" data-linker-extra='{"id": {{ $customer->id }}}'>更新</button>

{{-- 5. 下拉選單送自己的值 --}}
<select data-linker-call="assign" data-linker-value="user" data-linker-extra='{"ticket": 7}'>…</select>
```

::: tip extra 不是授權
`data-linker-extra` 裡的 id 一樣是使用者可改的輸入。伺服器要用 `#[Authorize]` 或 policy 檢查。
:::

## 二次確認

```blade
<button data-linker-call="delete"
        data-linker-args='{"id": 12}'
        data-linker-confirm="刪除後無法復原"
        data-linker-confirm-title="刪除客戶"
        data-linker-confirm-label="刪除"
        data-linker-confirm-danger>刪除</button>
```

## 一個元素掛多組觸發：`@linkerBind`

「打字時預查、離開欄位才送出」兩個時機要走不同方法：

```blade
<input name="keyword" @linkerBind([
    ['on' => 'input', 'call' => 'preview', 'debounce' => 300, 'args' => 'keyword'],
    ['on' => 'blur',  'call' => 'commit',  'args' => 'form'],
])>
```

也能放在 Blade 元件上（元件要輸出 `{{ $attributes }}`）：

```blade
<x-forms.input-text name="keyword" @linkerBind([...]) />
```

每組可以有自己的 `args` / `value` / `extra` / `debounce` / `confirm` / `prevent`。走 PHP 產生器，事件名、方法名、型別打錯在 **Blade 渲染時**就丟例外。

| 規則 | 行為 |
|---|---|
| 後來的取消先前的 | 新觸發清掉同元素還在等的 debounce |
| timer 是 per-binding | 掛在元素上，不會互相取消 |
| `prevent` 只預設給 `click` 與 `submit` | 其餘事件不擋預設行為 |

::: warning 純前端的預處理不要走 Linker
格式化、算字數、預覽是 `data-state-*` 的工作。第二組綁定留給真的需要伺服器的預查（查重、算金額）。否則 Linker 會變成 keyup handler。
:::

## 掛載點與物件是兩件事

```blade
<div @linker('customer') @renderObject('customerPanel', ['render', 'state:read', 'state:write'])>
```

- `@linker` 決定「呼叫哪個元件」
- `@renderObject` 決定「這塊 DOM 能不能讀寫 state、能不能 render」

元件回傳的 `data` 要用 `data-state-text` 顯示，或 pipeline 有 `state.set`，就需要對應權限。**兩個都要包到。**
