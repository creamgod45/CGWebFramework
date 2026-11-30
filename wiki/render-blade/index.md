# renderBlade 概觀

把一段 HTML 交給伺服器重畫，畫面上「使用者操作到一半的狀態」不會消失。

## 問題長什麼樣

`renderBlade` 的作法是：跟伺服器要一段 Blade 片段，然後**整段換掉**某個容器的 `innerHTML`。

好處是頁面邏輯留在 PHP，前端不用寫重複的樣板。壞處只有一個，但很痛：

```
使用者展開了第 3 列 → 按下「重新整理列表」→ 整塊 HTML 被換掉 → 展開狀態消失
```

因為「哪幾列被展開」過去記在 DOM 上（一個 class、一個 `hidden`、一個 JS 變數）。DOM 被換掉，記憶就跟著沒了。

**這套東西的解法：狀態一開始就不要放在 DOM 裡。**

## 三個角色

| 角色 | 檔案 | 一句話 |
|---|---|---|
| **物件** | `resources/js/renderObject.js` | 一段 DOM 的授權邊界，名稱同時是狀態的命名空間 |
| **狀態** | `resources/js/state.js` | 純記憶體 key-value，只活在這個分頁的這一次載入 |
| **綁定** | `resources/js/stateBind.js` | 把 `data-state-*` 接到狀態上，值變了自動改 DOM |

渲染本身在 `resources/js/renderBlade.js`。全部**不掛 `window`**。

## 五分鐘上手

### 1. 宣告一個物件

沒有這一步，底下所有屬性都會被拒絕（console 會說原因）。

```blade
<section @renderObject('demoBox', ['state:read', 'state:write'])>
    ...
</section>
```

- `'demoBox'` 是**名稱**，也是狀態的命名空間。
- 第二個參數是**允許清單**：`render`、`state:read`、`state:write`。

### 2. 放一個會記住的開關

```blade
<section @renderObject('demoBox', ['state:read', 'state:write'])
         data-state-init="open=false">
    <button type="button" data-state-toggle="open">切換</button>

    <div data-state-show="open">
        這一段的顯示與否被記住了
    </div>
</section>
```

到這裡**沒有寫任何 JS**。按下按鈕 → `demoBox:open` 翻面 → 訂閱它的 `data-state-show` 改 `hidden`。

### 3. 讓它撐過重新渲染

```blade
<section id="demo-box" @renderObject('demoBox', ['render', 'state:read', 'state:write'])>
    <button type="button" data-state-toggle="open">切換</button>
    <div data-state-show="open">這一段的顯示與否被記住了</div>

    <button type="button"
            data-cg-event="renderBlade"
            data-render-name="{{ \App\Http\Controllers\DemoController::class }}"
            data-render-target="#demo-box">重新向伺服器要這一塊</button>
</section>
```

整段 HTML 被換掉 → 新的 `data-state-show` 一綁上去就讀到 `open` 還是 `true` → 展開狀態自動回來。

允許清單多了 `render`：觸發渲染是另一個動作，要另外給。

伺服器那一側，Controller 要用 `CanRenderCallSafely` trait 並實作 `renderCallSafely()`，詳見[向伺服器要片段](./fragments)。

## 一次點擊的流程

```mermaid
sequenceDiagram
    autonumber
    actor U as 使用者
    participant DOM as DOM
    participant PM as permit()
    participant ST as 狀態
    participant RB as renderBlade()
    participant SV as 伺服器

    U->>DOM: 點按鈕
    DOM->>PM: 這顆按鈕可以 render 嗎？
    PM-->>DOM: ok，命名空間 = "demoBox"
    DOM->>RB: renderBlade({ name, target, params })
    RB->>SV: POST /{prefix}/render（狀態沒有跟去）
    SV-->>RB: HTML 片段
    RB->>DOM: 換掉 target 的 innerHTML
    RB->>DOM: 跑 script → CGEvent.bind() → bindState()
    ST-->>DOM: 新節點讀回舊值
```

重點在最後兩步：**插入新內容之後一定會重新掃描綁定**，所以「換掉 HTML」跟「保留狀態」不衝突。

## 繼續讀

- [物件與允許清單](./objects)
- [客戶端狀態](./state)
- [宣告式綁定](./bindings)
- [向伺服器要片段](./fragments)
