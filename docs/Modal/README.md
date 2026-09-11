# modal 彈出視窗

中心彈出、左側抽屜、右側抽屜。**開關不發請求。**

- 屬性產生器：[`app/Support/ModalAttributes.php`](../../app/Support/ModalAttributes.php)
- 元件外殼：[`resources/views/components/ui/modal.blade.php`](../../resources/views/components/ui/modal.blade.php)
- PHP 組合元件：[`app/Component/Modal/Modal.php`](../../app/Component/Modal/Modal.php)、[`app/Component/Drawer/Drawer.php`](../../app/Component/Drawer/Drawer.php)
- 行為：[`resources/js/modal.js`](../../resources/js/modal.js)
- 樣式：`resources/css/app.css` 的 `.cg-modal*`
- 活的例子：`/ticket/index`（一頁四個視窗，三種 variant 都在）

這份文件當你看過 [RenderBlade](../RenderBlade/README.md) 但沒看過這一層來寫。

---

## 1. 為什麼不是「再寫一個 JS 元件」

彈出視窗看起來只有「顯示／隱藏」，但真的要能用，至少有六件事：

```
進場動畫、退場動畫（要等 transition 結束才 display:none）
Esc 關閉、遮罩點擊關閉（但送出中的表單不能被誤觸關掉）
焦點移進去、Tab 不准跑出去、關掉後還給原本那顆按鈕
背景不要跟著捲（兩個視窗疊起來時只能解鎖一次）
```

每個模組自己寫一次，就是六個地方各錯一點。

這裡的切法是：**「開著還是關著」交給既有的客戶端狀態，其餘六件事收進一支 `modal.js`。**

好處是開關不用發明新機制 —— `@modalOpen` 展開出來就是 `data-state-set`，跟頁面上其他狀態切換一模一樣，所以：

- **打開視窗是 0 個請求**
- 重新渲染（renderBlade 換掉一整塊 HTML）視窗不會自己關掉，狀態不在 DOM 裡
- 伺服器要關掉它，回一個 `state.set` 就好，不需要新的動作

---

## 2. 五分鐘上手

```blade
<section @renderObject('demoPanel', ['state:read', 'state:write'])>

    <button type="button" @modalOpen('helpBox')>說明</button>

    <x-ui.modal name="helpBox" variant="center" :title="__('demo.help')">
        <p>這一段在第一次渲染就在 DOM 裡了。</p>

        <x-slot:footer>
            <button type="button" class="form-input-button fit" @modalClose('helpBox')>
                知道了
            </button>
        </x-slot:footer>
    </x-ui.modal>
</section>
```

**沒有寫任何 JS。** 按下去 → `demoPanel:helpBox` 這個 key 變成 `true` → `modal.js` 收到通知 → 拿掉 `hidden`、跑進場動畫、把焦點移進去。

三件事一定要對，否則按了沒反應（console 會說原因）：

1. 視窗與觸發鈕要在**同一個** `@renderObject` 裡 —— key 是照命名空間解析的
2. 那個物件要有 `state:read`（開得起來）
3. 要 Esc 與遮罩能關，還要 `state:write`

---

## 3. 三種 variant

| `variant` | 長相 | 什麼時候用 |
|---|---|---|
| `center` | 置中卡片，`max-w-2xl`，往上淡入 | 表單、確認、精靈 |
| `left` | 左側整高抽屜，`max-w-md` | 導覽、說明、篩選 |
| `right` | 右側整高抽屜，`max-w-md` | 明細預覽、活動紀錄 |

打錯字在 Blade 渲染時就丟例外，不會等到瀏覽器：

```
@modal 不認得的 variant：middle（可用：center left right）
```

---

## 4. 誰做什麼

```mermaid
flowchart LR
    subgraph 模板
        OPEN["@modalOpen('k')<br/>= data-state-set"]
        M["@modal('k', 'right')<br/>data-modal + hidden"]
    end

    subgraph Bundle
        SB["stateBind.js<br/>把點擊寫進狀態"]
        ST[("state.js<br/>k = true/false")]
        MJ["modal.js<br/>動畫 / Esc / 焦點 / 捲動鎖"]
        RB["renderBlade.js<br/>要 HTML 片段"]
    end

    SRV["伺服器<br/>state.set 關掉它"]

    OPEN --> SB --> ST
    M -. "訂閱同一個 key" .-> MJ
    ST --> MJ
    SRV --> ST
    RB -- "填 .cg-modal-body" --> M

    style ST fill:#4f46e5,color:#fff
    style SRV fill:#0f766e,color:#fff
```

`modal.js` **只做屬性做不到的事**。它不決定什麼時候開、不抓資料、不碰業務。

---

## 5. 一次開關的完整流程

```mermaid
stateDiagram-v2
    [*] --> 關著: 伺服器渲染時就帶 hidden
    關著 --> 開著: key 變 true
    note right of 開著
        1 記住現在的 activeElement
        2 拿掉 hidden
        3 強制算一次版面（不然沒有動畫起點）
        4 加上 is-open
        5 焦點移進面板
        6 推進 openStack、鎖背景捲動
    end note

    開著 --> 退場中: key 變 false（✕ / Esc / 遮罩 / 伺服器）
    note right of 退場中
        拿掉 is-open、加上 is-leaving
        焦點還給原本那顆按鈕
        等 transitionend（或 400ms 保險絲）
    end note

    退場中 --> 關著: 補上 hidden
    退場中 --> 開著: 這段期間又被打開
    開著 --> [*]: 節點被 renderBlade 換掉（sweep 收掉訂閱）
```

兩段式退場是刻意的：直接寫 `hidden` 會讓 `display:none` 立刻生效，`transition` 沒有時間跑。`transitionend` 沒來（`prefers-reduced-motion`、被 `display:none`）就靠 400ms 的保險絲收尾。

---

## 6. 內容從哪裡來

三種，**沒有一種需要 linker** —— 顯示一段 HTML 是 renderBlade 的事。

### 6.1 直接寫在 slot 裡（預設）

```blade
<x-ui.modal name="newTicket" variant="center" :title="__('ticket.wizard.title')" static>
    <div id="ticket-wizard-host">
        @include('partials.ticket.form', ['variant' => 'server'])
    </div>
</x-ui.modal>
```

第一次渲染就在 DOM 裡，開視窗 **0 個請求**。內容輕、或幾乎一定會被打開的就用這個。

### 6.2 觸發鈕自己帶內容過來

明細預覽這種「每次點的是不同一筆」用這個。一次點擊做兩件事，兩件都是宣告式的：

```blade
<button type="button"
        @renderBlade(TicketController::class, 'components', ['id' => $t->id, 'mode' => 'detail'], '#ticket-drawer-body')
        @modalOpen('ticketPreview')>
    快速預覽
</button>
```

`@renderBlade` 換掉抽屜 body 的內容，`@modalOpen` 把它打開。**1 個請求**，而且只在真的點下去的時候。

### 6.3 伺服器主動填 + 主動開

linker 的 pipeline：

```php
return $this->ok()
    ->call('render.fragment', ['target' => '#ticket-drawer-body', 'name' => …, 'params' => …])
    ->then('state.set', ['scope' => 'ticketList', 'key' => 'ticketPreview', 'value' => true]);
```

`state.set` 的 `scope` 是**視窗所在的 `@renderObject` 名稱**，`key` 是視窗的 key。兩個字串同時活在 PHP 與 Blade 裡，建議取常數（`TicketLinker::LIST_SCOPE` / `::MODAL`）—— 字面值寫兩份，改名時會有一邊沒改到，而且不會報錯。

### 6.4 目前**沒有**的：開啟時才載入

`data-render-auto` 是「頁面載入時」渲染，不是「開視窗時」，拿來當 lazy 是白花一趟。真正的 lazy（第一次開啟才 `renderBlade`，之後快取）還沒做。內容很重而且不一定會被看到時才需要它。

---

## 7. 屬性一覽

### 7.1 Blade directive

| 寫法 | 產出 |
|---|---|
| `@modal('k')` | `data-modal="k" data-modal-variant="center" role="dialog" aria-modal="true" tabindex="-1" hidden` |
| `@modal('k', 'right')` | 同上，`variant` 換掉 |
| `@modal('k', 'center', ['static' => true])` | 多一個 `data-modal-static` |
| `@modal('k', 'center', ['focus' => '[name=title]'])` | 多一個 `data-modal-focus` |
| `@modalOpen('k')` | `data-state-set="k=true"` |
| `@modalClose('k')` | `data-state-set="k=false"` |

`options` 認得四個 key：`static`、`focus`、`labelledby`、`describedby`。多打一個就丟例外。

### 7.2 `<x-ui.modal>` 的 props

| prop | 預設 | 說明 |
|---|---|---|
| `name` | 必填 | 狀態 key，也是這個視窗的識別 |
| `variant` | `center` | `center` / `left` / `right` |
| `title` | `null` | 有值才畫 `<h2>`，並自動接上 `aria-labelledby` |
| `static` | `false` | 遮罩與 Esc 不關閉。✕ 仍然可用 |
| `focus` | `null` | 開啟時聚焦哪個元素（選擇器）。省略就是面板裡第一個可聚焦的 |

slot：預設 slot 進 `.cg-modal-body`，具名 slot `footer` 進 `.cg-modal-foot`（沒給就不畫）。

其餘屬性走 `$attributes`，會併到最外層那個 div 上。

### 7.3 JS 讀得到的屬性

| 屬性 | 作用 |
|---|---|
| `data-modal` | 狀態 key。空的 → warn 並略過 |
| `data-modal-variant` | 只給 CSS 用，`modal.js` 不看 |
| `data-modal-static` | 有這個屬性就擋掉 Esc 與遮罩 |
| `data-modal-focus` | 開啟時聚焦的選擇器，在 `.cg-modal-panel` 裡找 |
| `data-modal-dismiss` | 點到就關。元件放在遮罩上 |

---

## 8. CSS 結構

```
.cg-modal.cg-modal--center        position:fixed，開著時加 .is-open
├─ .cg-modal-backdrop             遮罩，帶 data-modal-dismiss
└─ .cg-modal-panel                tabindex="-1"，transition 掛在這一層
   ├─ .cg-modal-head              標題 + .cg-modal-close
   ├─ .cg-modal-body              overflow-y:auto，內容放這裡
   └─ .cg-modal-foot              有 footer slot 才有
```

| class | 誰加的 | 意思 |
|---|---|---|
| `.is-open` | `modal.js` | 進場完成的狀態（遮罩不透明、面板歸位） |
| `.is-leaving` | `modal.js` | 退場中。給需要不同退場曲線的頁面當掛鉤 |
| `.cg-modal-lock` | `modal.js` | 加在 `<html>` 上。用 `openStack` 的長度算，不是布林 |

`transitionend` 監聽的是 `.cg-modal-panel`。要換動畫就改那一層的 `transition`，別把它拿掉 —— 拿掉之後退場只剩 400ms 的保險絲，看起來會卡一下。

`prefers-reduced-motion: reduce` 時 `transition` 關掉，兩段式流程照常，只是沒有過場。

---

## 9. 為什麼不用 `data-state-show`

`data-state-show` 也能開關一個元素，而且不用寫 `modal.js`。不用它的理由只有一個，但是硬的：

**它直接寫 `hidden`，`display:none` 立刻生效，退場動畫沒有時間跑。**

`data-modal` 訂閱的是同一個 key、語意完全一樣，只是多了「先跑完退場再 `hidden`」這一段，以及焦點與捲動鎖。

所以：**視窗用 `data-modal`，視窗裡面的區塊照常用 `data-state-show` / `data-state-is`。**

---

## 10. 疊起來、換掉、清乾淨

| 情況 | 行為 |
|---|---|
| 兩個視窗同時開 | `openStack` 後進先出。Esc 關最上面那個 |
| 捲動鎖 | 用 `openStack.length` 算，關掉其中一個不會提早解鎖 |
| 節點被 renderBlade 換掉 | 下一次 `bindModals()` 的 `sweep()` 退訂、移出 `openStack`、解鎖 |
| `page` 模式整頁換掉 | 同上 —— `cg:rendered` 的 root 是 `body`，掃得到 |
| 重複掃描 | `WeakMap` 記過的元素直接略過，不會綁兩次 |

綁定時機與 `bindState()` 一樣：頁面 boot 一次（`app.js`，**排在 `bindState` 之後**，因為初值由 `data-state-init` 寫入），之後每次 `cg:rendered` 再一次。

---

## 11. 常見症狀

| 症狀 | 先看 |
|---|---|
| 按了完全沒反應 | console 有沒有「這個元素不在任何 `data-render-blade-object` 裡面」 |
| 視窗開得起來但 Esc / 遮罩關不掉 | 物件的允許清單少了 `state:write`（`modal.js` 會 warn） |
| 觸發鈕在視窗外，按了開的是別的東西 | 兩者不在同一個 `@renderObject`，key 落在不同命名空間 |
| 開了但沒有動畫，直接跳出來 | 有人在同一個元素上又加了 `data-state-show` |
| 關掉之後背景還是不能捲 | 視窗節點被換掉而沒有經過 `bindModals()`；片段插入要走 renderBlade 才會發 `cg:rendered` |
| 焦點跑到背景去 | 面板裡一個可聚焦元素都沒有，而 `.cg-modal-panel` 的 `tabindex="-1"` 被覆寫掉了 |
| 伺服器說關了但沒關 | `state.set` 的 `scope` 打錯 —— 那是**物件名稱**，不是視窗 key |

---

## 12. Code review 檢查表

- [ ] 視窗與它的觸發鈕在同一個 `@renderObject` 裡
- [ ] 那個物件有 `state:read`；需要 Esc / 遮罩關閉的還要 `state:write`
- [ ] 表單類的視窗有 `static`，不會被誤觸清掉填到一半的東西
- [ ] 視窗有 `title`（或自己給 `labelledby`）—— 沒有的話讀螢幕的人不知道開了什麼
- [ ] 內容輕就 `@include`，不要為了「乾淨」多打一趟
- [ ] 伺服器 `state.set` 用的 scope / key 取常數，不是字面值
- [ ] 沒有在同一個元素上同時放 `data-modal` 與 `data-state-show`

---

## 13. 名詞表

| 名詞 | 意思 |
|---|---|
| **視窗 key** | `data-modal` 的值。開關狀態記在這個 key 上，同時是這個視窗的識別 |
| **命名空間** | 最近的 `@renderObject` 名稱。實際的狀態 key 是 `名稱:視窗key` |
| **variant** | 進場方式：`center` / `left` / `right`。只影響 CSS |
| **static** | 遮罩與 Esc 不關閉。✕ 不受影響 |
| **openStack** | 目前開著的視窗，後進先出。Esc 與捲動鎖都看它 |
| **sweep** | 每次 `bindModals()` 開頭掃掉已經不在 DOM 上的視窗 |
