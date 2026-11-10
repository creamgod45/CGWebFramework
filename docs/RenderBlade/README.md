# render-blade 物件與客戶端狀態

把一段 HTML 交給伺服器重畫，畫面上的「使用者操作到一半的狀態」不會消失。

- [spec.md](spec.md) — 規格書。每個屬性、每個 API、每種邊界情況的精確定義
- [troubleshooting.md](troubleshooting.md) — console 訊息對照表與常見症狀
- [case-study-note.md](case-study-note.md) — 拿這套設計做一個完整模組（Notebook 筆記）之後的回顧：撞到的現實問題、安全問題、設計缺口
- 實測頁：`/calculator-demo`（計算機）、`pages/render-demo.blade.php`（四種 method）

這份文件當你完全沒看過這套東西來寫。從「為什麼要有它」開始。

---

## 1. 問題長什麼樣

`renderBlade` 的作法是：跟伺服器要一段 Blade 片段，然後**整段換掉**某個容器的 `innerHTML`。

好處是頁面邏輯留在 PHP，前端不用寫一份重複的樣板。壞處只有一個，但很痛：

```
使用者展開了第 3 列 → 按下「重新整理列表」→ 整塊 HTML 被換掉 → 展開狀態消失
```

因為「哪幾列被展開」這件事，過去是記在 DOM 上的（一個 class、一個 `hidden` 屬性、一個 JS 變數）。DOM 被換掉，記憶就跟著沒了。

一般的解法是「換之前先把狀態抄下來，換完再貼回去」，每個元件都要自己寫一次，寫錯就是 bug。

**這套東西的作法是：狀態一開始就不要放在 DOM 裡。**

---

## 2. 三個角色

```mermaid
flowchart LR
    subgraph 模板["Blade 模板（你寫的）"]
        OBJ["@renderObject<br/>授權 + 命名空間"]
        ATTR["data-state-*<br/>綁定屬性"]
        TRIG["data-cg-event<br/>觸發屬性"]
    end

    subgraph Bundle["JS bundle（不掛 window）"]
        BIND["stateBind.js<br/>掃描並訂閱"]
        PERM["renderObject.js<br/>查允許清單"]
        ST[("state.js<br/>記憶體 key-value")]
        EV["Events/*.js<br/>你的邏輯"]
        RB["renderBlade.js<br/>要片段、插入、重綁"]
    end

    SRV["伺服器<br/>Controller + 驗證"]

    ATTR --> BIND
    TRIG --> RB
    TRIG --> EV
    BIND -- "先問可不可以" --> PERM
    EV -- "先問可不可以" --> PERM
    OBJ -. "允許清單 + 名稱" .-> PERM
    BIND <--> ST
    EV <--> ST
    EV --> RB
    RB -- "只送明挑的 params" --> SRV
    SRV -- "HTML 片段" --> RB
    RB -- "插入後重新掃描" --> BIND

    style ST fill:#4f46e5,color:#fff
    style SRV fill:#0f766e,color:#fff
```

| 角色 | 檔案 | 一句話 |
|---|---|---|
| **物件** | [renderObject.js](../../resources/js/renderObject.js) | 一段 DOM 的授權邊界，名稱同時是狀態的命名空間 |
| **狀態** | [state.js](../../resources/js/state.js) | 純記憶體的 key-value，只活在這個分頁的這一次載入 |
| **綁定** | [stateBind.js](../../resources/js/stateBind.js) | 把 `data-state-*` 接到狀態上，值變了自動改 DOM |

三件事都**不掛 `window`**。頁面唯一的入口是 HTML 屬性；要寫邏輯就寫成 CGEvent，那是 bundle 內部的程式碼。

---

## 3. 五分鐘上手

### 步驟一：宣告一個物件

沒有這一步，底下所有屬性都會被拒絕（console 會說原因）。

```blade
<section @renderObject('demoBox', ['state:read', 'state:write'])>
    ...
</section>
```

- `'demoBox'` 是**名稱**，也是狀態的命名空間。同一頁放兩份就取兩個名字。
- 第二個參數是**允許清單**。只寫得到的動作才能用：`render`、`state:read`、`state:write`。

### 步驟二：放一個會記住的開關

```blade
<section @renderObject('demoBox', ['state:read', 'state:write'])>
    <button type="button" data-state-toggle="open">切換</button>

    <div data-state-show="open">
        這一段的顯示與否被記住了
    </div>
</section>
```

到這裡為止**沒有寫任何 JS**。按下按鈕 → `open` 這個 key 在狀態裡翻面 → 訂閱它的 `data-state-show` 收到通知 → 改 `hidden`。

實際存進去的 key 是 `demoBox:open`（名稱 + 冒號 + key）。

要給初值就加 `data-state-init`，寫在物件容器上一次宣告完：

```blade
<section @renderObject('demoBox', ['state:read', 'state:write'])
         data-state-init="open=true count=0">
```

`k=v` 空白分隔，值會先試 `JSON.parse`（`0` 是數字、`true` 是布林、`list` 是字串）。**只在 key 還不存在時寫入**，所以重新渲染不會把使用者操作過的值蓋回去。值裡需要空白就改 JSON 物件寫法：`data-state-init='{"title": "hello world"}'`。

### 步驟三：讓它撐過重新渲染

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

按「重新向伺服器要這一塊」→ 整段 HTML 被換掉 → 新的 `data-state-show` 一綁上去就讀到 `open` 還是 `true` → 展開狀態自動回來。

注意允許清單多了 `render`：觸發渲染是另一個動作，要另外給。

---

## 4. 心智模型（四句話）

1. **狀態不住在 DOM 裡。** DOM 只是它的顯示器。換掉顯示器不會影響內容。
2. **名稱就是命名空間。** 兩個物件叫不同名字，狀態就完全隔離；同一份模板可以放兩次。
3. **宣告式只負責顯示與記錄。** 「算東西」一律寫成 CGEvent —— 那裡才 import 得到狀態。
4. **狀態不出瀏覽器。** 要讓伺服器知道，自己挑值放進 `params`，然後伺服器重驗一次。

---

## 5. 一次點擊的完整流程

以計算機的「用伺服器算」為例，看誰在什麼時候做了什麼：

```mermaid
sequenceDiagram
    autonumber
    actor U as 使用者
    participant DOM as 瀏覽器 DOM
    participant CE as CGEvent<br/>(calcServer)
    participant PM as permit()
    participant ST as 狀態存放區
    participant RB as renderBlade()
    participant SV as 伺服器

    U->>DOM: 點按鈕
    DOM->>CE: click → fireEvent
    CE->>PM: 這顆按鈕可以 state:write 嗎？
    PM->>DOM: 往上找 data-render-blade-object
    PM-->>CE: ok，命名空間 = "calcA"
    CE->>ST: 讀 acc / op / entry / precision
    ST-->>CE: 值
    CE->>RB: renderBlade({ params: 明挑的四個值 })
    RB->>SV: POST /{prefix}/render（狀態本身沒有跟去）
    SV->>SV: 驗型別、驗運算子、擋除以零
    SV-->>RB: HTML 片段
    RB->>DOM: 換掉 target 的 innerHTML
    RB->>DOM: 重跑 script、CGEvent.bind()、bindState()
    Note over DOM,ST: 新節點一綁上去就讀回舊值<br/>顯示器、記憶值、紙帶都還在
    ST-->>DOM: 目前值
```

重點在最後兩步：**插入新內容之後一定會重新掃描綁定**，所以「換掉 HTML」跟「保留狀態」不衝突。

---

## 6. 狀態活多久

```mermaid
stateDiagram-v2
    [*] --> 空的: 頁面載入
    空的 --> 有值: set() / 綁定收下 HTML 預設值
    有值 --> 有值: components / isolated / toast 重新渲染
    有值 --> 有值: page 模式換頁（body 換掉，document 沒換）
    有值 --> 空的: clear()（登出、存檔成功）
    有值 --> [*]: 重新整理 / 關分頁 / 整頁導頁（pagehide）
    有值 --> [*]: 上一頁、下一頁（bfcache 還原視同新載入）
```

- **另一個分頁看不到。** 純記憶體，沒有 storage、沒有跨分頁同步管道。
- **重新整理一定歸零。** 這是刻意的，不是還沒做完 —— 所以它不是草稿保存機制。

---

## 7. 情境食譜

### 7.1 分頁（tab）

```blade
<nav>
    <button type="button" data-state-set="tab=list"  data-state-class="tab:is-current">清單</button>
    <button type="button" data-state-set="tab=chart" data-state-class="tab:is-current">圖表</button>
</nav>
```

`data-state-class="tab:is-current"`：`tab` 有值就加上 `is-current`。

要比較值就用 `data-state-is-class="tab=list:is-current"` —— 六個比較運算子（`=` `!=` `>` `>=` `<` `<=`），右邊只能是字面值。分號可以串多條規則，步驟卡片就是靠這個同時上 `is-current` 與 `is-done`。

**屬性裡沒有算術運算式**：可以比較，不能運算。`a+b`、`step=max-1` 這種要在 CGEvent 裡算完再寫進狀態（見 [spec.md 的已知缺口](spec.md#已知缺口)）。

### 7.2 表單：驗證失敗重渲染也不丟字

```blade
<form @renderObject('customerForm', ['render', 'state:read', 'state:write'])>
    <input name="name" data-state-bind="name" value="{{ $customer->name }}">
</form>
```

第一次渲染：狀態是空的 → 收下伺服器給的 `value`。
之後重渲染：狀態有值 → 蓋回欄位，使用者未存檔的編輯留著。

**存檔成功那條路要清掉**，否則舊狀態會蓋掉伺服器回傳的新值：

```js
state.scope('customerForm').clear();
```

### 7.3 相依欄位

```blade
<select name="method" data-state-bind="method">…</select>
<div data-state-show="needsAddress">…地址欄…</div>
```

`needsAddress` 是衍生值，要在 CGEvent 裡算出來寫回去。綁定層沒有 computed。

### 7.4 篩選條件送伺服器

```js
const s = state.scope('customerPanel');

renderBlade({
    name: '…CustomerController',
    method: 'components',
    target: '#customer-panel',
    params: { keyword: s.get('keyword', ''), sort: s.get('sort', 'id') },
});
```

**明挑**，不要 `s.all()` 整包倒過去。倒過去等於把前端結構洩漏成 API 契約。

### 7.5 同一份模板放兩次

```blade
<section @renderObject('calcA', [...])>@include('partials.calculator')</section>
<section @renderObject('calcB', [...])>@include('partials.calculator')</section>
```

模板裡的 key 一個字都不用改。事件裡用 `permit(element, …)` 拿到的名稱決定要寫哪一份。

### 7.6 跨物件共用一個值

```blade
<span data-state-text="@theme"></span>
```

`@` 前綴跳出命名空間，走全域 key。權限仍以所在物件為準。

---

## 8. 怎麼管理

### 命名

| 東西 | 慣例 | 例 |
|---|---|---|
| 物件名稱 | camelCase，對應那塊 UI 的職責 | `customerPanel`、`calcA` |
| key | camelCase，動詞開頭代表布林 | `keyword`、`showTape`、`hasMemory` |
| 全域 key | 少用，且要能一眼看出是共用的 | `@theme`、`@sidebarOpen` |

### 什麼可以放

可以：分頁、展開/收合、篩選條件、排序、頁碼、捲動位置、未存檔的輸入、精靈走到第幾步、剛剛選了哪一筆。

不可以：權限、金額、購物車內容、任何伺服器要信任的東西、密碼、`File` 物件。

判斷法：**「使用者自己用 DevTools 把這個值改掉，最壞會怎樣？」** 答案是「畫面怪怪的」就可以放；答案是「他拿到不該有的東西」就不行。

### 什麼時候要主動清

| 時機 | 做法 |
|---|---|
| 存檔成功 | `scope.clear()`，否則舊輸入蓋掉伺服器新值 |
| 切換到另一筆資料 | `scope.clear()` 或改用不同物件名稱 |
| 登出 | 不用管，登出是整頁導向，`pagehide` 會清 |

### Code review 檢查表

- [ ] 每個用到 `data-state-*` / `data-cg-event="renderBlade"` 的區塊都有 `@renderObject`
- [ ] 允許清單只給用得到的動作（唯讀區塊不要給 `state:write`）
- [ ] 送伺服器的 `params` 是明挑的，不是整包狀態
- [ ] 伺服器端對每個 param 都自己驗過，沒有「前端已經檢查過了」的假設
- [ ] 存檔成功路徑有清狀態
- [ ] 手寫的 `subscribe()` 有收 `off()`（`data-state-*` 那條路是自動的）
- [ ] 沒有把密碼、檔案、金額放進狀態

---

## 9. 名詞表

| 名詞 | 意思 |
|---|---|
| **物件（render-blade object）** | 帶 `data-render-blade-object` 的元素。授權邊界 + 命名空間 |
| **允許清單** | `data-render-allow` 列出的動作。沒列 = 拒絕 |
| **命名空間** | 物件名稱。實際 key = `名稱:key` |
| **綁定** | `data-state-*` 屬性與狀態之間的訂閱關係 |
| **片段（fragment）** | 伺服器回傳、被插進畫面的那段 HTML |
| **method** | 插入方式：`components` / `isolated` / `toast` / `page` |
| **CGEvent** | `resources/js/Events/` 底下的事件類別，用 `data-cg-event` 觸發 |

---

## 10. 接下來

- 要精確定義（值格式、優先序、邊界情況）→ [spec.md](spec.md)
- 東西沒反應、console 有紅字 → [troubleshooting.md](troubleshooting.md)
- 要做彈出視窗（中心彈出 / 左右抽屜）→ [../Modal/README.md](../Modal/README.md)
- 想看活的例子 → `/calculator-demo`
