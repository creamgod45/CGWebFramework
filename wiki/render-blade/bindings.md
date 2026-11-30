# 宣告式綁定

`data-state-*` 屬性把 DOM 接到狀態上。值變了自動改 DOM，不用寫 JS。

所有屬性都要放在允許對應動作的 [`@renderObject`](./objects) 裡。

## 屬性一覽

| 屬性 | 值格式 | 權限 | 作用 |
|---|---|---|---|
| `data-state-bind` | `key` | `state:write` | 欄位 ↔ 狀態雙向 |
| `data-state-text` | `[!]key` | `state:read` | 狀態 → `textContent` |
| `data-state-show` | `[!]key` | `state:read` | 狀態 → `hidden` |
| `data-state-class` | `[!]key:className` | `state:read` | 狀態 → `classList.toggle` |
| `data-state-is` | `key<運算子>值` | `state:read` | 比較結果 → `hidden` |
| `data-state-is-class` | `key<運算子>值:className[; …]` | `state:read` | 比較結果 → class |
| `data-state-set` | `key=值` | `state:write` | 點擊寫入 |
| `data-state-toggle` | `key` | `state:write` | 點擊翻面 |
| `data-state-init` | `k=v k=v` 或 JSON | `state:write` | 一次性初值 |

前綴：

- `!` —— 取反（只有 text / show / class 支援）。
- `@` —— 跳出命名空間走全域 key，可併用：`!@theme`。

## 初值：`data-state-init`

```blade
<section @renderObject('calcA', ['state:read', 'state:write'])
         data-state-init="display=0 memory=0 showTape=false">
```

- 值先試 `JSON.parse`：`0` 是數字、`true` 是布林、`list` 是字串。
- **只在 key 不存在時寫入** —— 重新渲染不會蓋掉使用者操作過的值。
- 值要含空白就改 JSON：`data-state-init='{"title": "hello world"}'`。

## 欄位雙向：`data-state-bind`

```blade
<input name="name" data-state-bind="name" value="{{ $customer->name }}">
```

優先序：**state 已有值 > HTML 的 value > 不動**。

- 第一次渲染：狀態是空的 → 收下伺服器給的 `value`。
- 之後重渲染：狀態有值 → 蓋回欄位，未存檔的編輯留著。
- 欄位有焦點時不會被寫回，打字不會跳游標。

| 元素 | 讀出型別 |
|---|---|
| checkbox | boolean |
| radio | 選中那顆的 `value`（同一組綁同一個 key） |
| number / range | number（空字串 → `null`） |
| `<select multiple>` | string[] |
| 其他 | string |

::: danger 不要綁 `type="file"`
會存到 `C:\fakepath\…`。檔案請走 FileDrop。
:::

## 比較：`data-state-is` / `data-state-is-class`

六個運算子：`=` `!=` `>` `>=` `<` `<=`，右邊只能是**字面值**。

```blade
<div data-state-is="step=2">第二步</div>

<li data-state-is-class="step=2:is-current; step>2:is-done">付款</li>
```

分號串多條規則。`2` 與 `"2"` 視為相等；兩邊都能轉數字就比數字。

::: info 沒有算術
可以比較，不能運算：沒有 `a+b`、沒有 `step=max-1`。要算東西寫成 CGEvent，或讓伺服器回值。
:::

## 範例：分頁（tab）

```blade
<section @renderObject('report', ['state:read', 'state:write']) data-state-init="tab=list">
    <nav>
        <button type="button" data-state-set="tab=list"  data-state-is-class="tab=list:is-current">清單</button>
        <button type="button" data-state-set="tab=chart" data-state-is-class="tab=chart:is-current">圖表</button>
    </nav>

    <div data-state-is="tab=list">…清單…</div>
    <div data-state-is="tab=chart">…圖表…</div>
</section>
```

## 什麼時候掃描

| 何時 | root |
|---|---|
| 頁面 boot | `document` |
| 每次片段插入後 | 插入點 |

順序固定：inline `<script>` → `CGEvent.bind()` → `bindState()` → `renderBladeAuto()`。

- 每個元素的每個 slot 只綁一次（`WeakMap`），不怕重複掃描。
- 節點被換掉後訂閱自動退掉，**呼叫端不用做任何事**。
- 自己用 `innerHTML` 插進去的 HTML **不會**被掃描 —— 一律經過 renderBlade。
