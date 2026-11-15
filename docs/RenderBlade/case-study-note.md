# 實作回顧：Notebook 小筆記

拿這套設計實際做一個模組（資料表 → 選單 → 列表 → 表單 → 明細），把撞到的東西記下來。

程式碼：[NoteController](../../app/Http/Controllers/NoteController.php)、[note.js](../../resources/js/Events/note.js)、[partials/note](../../resources/views/partials/note)、[migration](../../database/migrations/2026_08_19_000000_create_note_tables.php)。

---

## 做了什麼

| 層 | 東西 |
|---|---|
| 資料 | `notebook`（分類）、`note`（筆記）、`note_tag`（標籤）、`pivot_note_tag`（中間表） |
| 模型 | `Notebook`、`Note`、`NoteTag` + `NotePolicy`、`NotebookPolicy` |
| 請求 | `NoteRequest`（標籤字串拆解、分類擁有權、長度上限） |
| 控制器 | `NoteController`：index / view / create / update / archive / delete + `renderCallSafely` 四種 mode |
| 選單 | `MenuViewComposer::GROUPS` 加 `note`，`RENDERABLE` 加 `note.index` |
| 前端 | `noteFilter` / `noteEdit` / `noteReset` / `noteCount` / `noteDelete` 五支 CGEvent |
| 綁定 | 篩選列、精簡模式、表單草稿、字數統計 |

**沒做**：分類（notebook）的 CRUD 介面。資料表與關聯都在，但新增分類目前只能從資料庫塞。做下去等於再一個完整模組，跟這次要驗證的東西無關。

---

## 現實問題

### 1. `params` 上限 2048 直接決定了功能邊界

`params.*` 的規則是「純量字串、最長 2048」。筆記內容允許 16000 字元 —— **內容不可能經過 render-blade**。

所以「自動存草稿」「即時預覽」這類需求，只能走一般的 `POST` 表單，不能用 render-blade 的 params 傳。這不是 bug，是這條管道的定位：它傳的是「要渲染什麼」的指令，不是資料本身。文件之前沒把這句話說出來。

### 2. view composer 只認 query string，render-blade 送的是 POST params

`NoteViewComposer` 要同時服務兩條路徑（正常導頁、render-blade）。正常導頁只有 query string 可用，所以 render-blade 這邊得配合 —— 加了 [`bridgeFilters()`](../../app/Http/Controllers/NoteController.php) 把 params 搬進 `$request->query`。

少了這段，症狀是：從選單換頁進來的列表永遠是「沒有篩選」，而且 paginator 產生的分頁連結也不帶條件。

### 3. 分頁連結會把狀態全部沖掉

`$notes->links()` 產生的是普通 `<a href>` → 點下去是整頁導向 → `pagehide` → 客戶端狀態歸零。使用者按下一頁，篩選條件（存在狀態裡的那份）與精簡模式就沒了。

三個選項：分頁改成 render-blade 事件、把篩選同時放進 URL、或接受。這次選第三個並記錄下來 —— 但這代表**任何有分頁的列表都會撞到同一件事**，不是這個模組的特例。

### 4. 一次性 token 池 16 個，搜尋框不能每鍵一渲染

`RenderBladeController::POOL = 16`。搜尋框如果讓綁定層自己觸發請求，連打二十個字就把池子吃光，接下來全部 419。

`noteFilter` 因此做了 400ms debounce。**這反過來證明「綁定層故意不發請求」是對的設計** —— 如果 `data-state-bind` 自帶 auto-reload，這個坑會在每個模組重演一次。

### 5. CGEvent 與 `data-state-bind` 掛在同一個元素上，順序會咬人

`CGEvent.bind()` 先註冊，`bindState()` 後註冊 → 事件執行時狀態還是**舊值**。

計算機 demo 撞過一次（小數位數下拉），筆記的篩選欄再撞一次。同一個坑出現兩次就不是偶然，是 API 缺陷：目前的解法是事件自己讀 `element.value` 或先寫回 state，兩種都得靠開發者記得。

**該修**：讓 `bindState()` 排在 `CGEvent.bind()` 前面，或提供一支 `syncFromElement(element)` 讓事件開頭呼叫。

### 6. `[hidden]` 會被作者 CSS 蓋掉

`data-state-show` 是切 `hidden` 屬性，而 `[hidden] { display: none }` 來自瀏覽器預設樣式表 —— **任何作者寫的 `display` 都贏過它**。篩選列的 `label` 有 `flex`，所以那些元素藏不起來。

補了一條 `[hidden] { display: none !important }`。這件事規格書之前沒寫，任何用了 flex/grid 的專案都會踩。

### 7. 命名空間帶動態 id 會累積

表單用 `noteForm:{id}` 當物件名稱，換筆記時命名空間跟著換，上一篇的草稿不會流到下一篇。代價是**每編輯一篇就留下一份狀態，頁面生命週期內只增不減** —— 沒有 GC。

單頁操作久了會累積（一篇筆記的草稿大約幾 KB，實務上撞不到上限，但這是結構性的）。而且冒號同時是 scope 的分隔符，`noteForm:3` 與 `scope('noteForm').scope('3')` 在儲存層是同一個 key —— 語意重疊，遲早會有人踩到。

### 8. 存檔成功剛好被整頁導向救了

`create` / `update` 回 `redirect()` → 整頁導向 → 狀態自然清空，不會出現「舊草稿蓋掉伺服器新值」。

但如果哪天把存檔改成 render-blade 局部更新，就必須手動 `scope.clear()`，而且**沒有任何機制會提醒你**。這是設計缺口，見下面。

### 9. 沒有 computed 與清單渲染，兩個都遇到了

- 字數統計是衍生值 → 一支 `noteCount` 事件。
- 標籤 chips 是清單 → 這次剛好由伺服器渲染，所以沒事；但若要做「輸入標籤時即時顯示 chips」就只能自己拼字串。

### 10. 選單會自動吸收新路由

`MenuViewComposer::childrenOf()` 會把 `note.*` 底下所有「無必填參數的 GET 路由」變成子選單。這次剛好只有 `index`（`view/{note}` 有參數被排除），結果正確。

但這代表**以後新增任何 GET 頁面都會自動出現在選單裡**，不想要就得改成有參數或改名。

### 11. `firstOrCreate` 會安靜地吃掉不在 `$fillable` 的欄位

實際跑起來第一個炸掉的就是這個（PostgreSQL）：

```
SQLSTATE[23502]: null value in column "user_id" of relation "note_tag" violates not-null constraint
SQL: insert into "note_tag" ("name", "updated_at", "created_at") values (…)
```

`NoteTag::firstOrCreate(['user_id' => $id, 'name' => $name])` 的第一個參數同時
當「查詢條件」與「建立時的欄位」，而後者走 mass assignment —— `user_id`
刻意不在 `$fillable`（擁有權不該被表單決定），於是**被丟掉且不報錯**，
insert 只帶 `name`。

教訓：**查詢條件與寫入欄位是兩回事，不要讓同一個陣列兼任。** 改成
`where()` 找、找不到就 `new` + 明確指派 `user_id`，跟 `create()` 對 note
的作法一致（見 `tagId()`）。

同一個坑會出現在任何「擁有權欄位不可 fillable」的模型上，也就是所有
多租戶資料表。

### 12. 片段自帶選單 → 在元件裡面長出第二個頁首

實測回報：勾「只看已封存」之後，元件裡面出現了一整頁。

`renderCallSafely` 對 `mode=list` 寫死 `'standalone' => true`，於是不管用哪種 method
回傳的都是「含選單列的整頁」。用 `page` 模式（選單換頁）時正確，用 `components`
模式（篩選重載）時就是把一整頁塞進一個 div。

**`standalone` 該看 `$method`，不是看 `$mode`。** 同樣的寫法也在
`CustomerController` 裡（`mode=list` 一律 standalone），只是那邊目前只有選單會呼叫，
還沒撞到。

### 13. 根節點不能同時是「物件」又是「注入點」

原本列表 partial 的根 `<div>` 同時掛了 `id="note-list-host"`（重渲染目標）與
`@renderObject`。往自己身上重渲染的結果是：**自己裡面又長出一個同 id 的自己**，
物件也巢狀了兩層。

規則：注入點要在物件外面，或者物件裡面另外開一個注入點。這次選後者 ——
只換 `#note-list-results`。

### 14. 重新渲染會吃掉焦點

篩選欄原本跟結果在同一塊，重渲染時搜尋框被換成新節點 —— 值靠 `data-state-bind`
接得回來，**焦點與游標位置接不回來**，使用者打字打到一半游標就跳掉。

拆成 `list`（外殼 + 篩選欄）與 `results`（只有結果）兩個片段之後就沒事了。
這也是「重渲染的範圍要盡量小」的實際理由 —— 不只是效能。

### 15. `@lang` 不逃逸

寫成 `@lang('note.mode.edit', ['title' => $note->title])` 時，標題是**原樣輸出**的：
Blade 的 `@lang` 直接 `echo` 翻譯結果，不過 `e()`。標題存一段 `<script>` 就是
儲存型 XSS。

改成 `{{ __('note.mode.edit', [...]) }}`。`customer/form.blade.php` 本來就是這樣寫的，
是我沒照抄。**帶使用者資料的翻譯一律用 `{{ __() }}`，不要用 `@lang`。**

這條是靠實際渲染測出來的 —— 純看程式碼很容易漏掉，因為兩種寫法長得幾乎一樣。

### 16. `lang:cache` 要重跑

`window.__('note.confirm_delete')` 走的是匯出的翻譯快取。新增 `lang/en/note.php`（fallback 語系決定 group 清單）之後要跑 `php artisan lang:cache`，否則前端拿到的是 key 本身。

---

## 安全問題

| # | 問題 | 這次的處理 |
|---|---|---|
| 1 | `renderBlade` 路由可由訪客呼叫 | `renderCallSafely()` 第一行 `abort_unless(auth()->check(), 403)`，之後每個 id 都過 `Gate::authorize`。忘了就是任意讀取他人筆記 |
| 2 | `notebook_id` 是使用者可控的外鍵 | `Rule::exists('notebook','id')->where('user_id', $userId)`。少了 `where` 就能把自己的筆記塞進別人的分類（寫入型 IDOR） |
| 3 | 標籤跨使用者共用會洩漏 | `note_tag` 帶 `user_id`，unique 是 `(user_id, name)`。共用一張表會讓人推測別人用過什麼標籤 |
| 4 | `LIKE` 的萬用字元 | `%`、`_`、`\` 都逃逸。不逃逸的話使用者輸入 `%` 就是全表掃描，屬於可觸發的資源耗盡 |
| 5 | JSON 放進 HTML 屬性 | 用 `{{ json_encode(...) }}` 而不是 `@json(...)`：前者會過 `e()`，引號變實體，屬性斷不掉。這是這套設計「屬性是資料不是程式碼」的邊界 |
| 6 | 換行渲染 | `nl2br(e($body))`。順序反過來（`e(nl2br(...))`）會把 `<br>` 逃掉；而 `{!! nl2br($body) !!}` 直接就是 XSS |
| 7 | 破壞性動作的 HTTP 動詞 | 封存/刪除都是 `POST` + CSRF。掛在 GET 上會被瀏覽器預抓、被 `<img>` 觸發 |
| 8 | Mass assignment | `Note::$fillable` 不含 `user_id`、`archived_at` —— 擁有權與封存狀態不該被表單欄位決定 |
| 9 | 存在性洩漏 | `findOrFail` → 404，policy 失敗 → 403，兩者可區分。這裡的 id 不是機密（是自己的筆記），選了可讀性；換成別人的資源就該一律 404 |
| 10 | 儲存膨脹 | 標籤最多 10 個、每個 32 字元，內容 16000 字元。沒有上限就是免費的儲存空間 |
| 11 | `firstOrCreate` 掉欄位 | 見現實問題 #11。這次是 not null 擋下來；若 `user_id` 允許 null，結果會是**一張沒有主人的標籤**，其他使用者的查詢條件 `where('user_id', …)` 掃不到它，但它會佔用 `(user_id, name)` 的 unique 空間 |
| 12 | 客戶端狀態可被竄改 | `archived=1`、`notebook=99` 都改得動，但查詢一律先 `ownedBy(user->id)`，改了也只是看到自己的東西。**狀態可信與否從來不是客戶端的事** |

| 13 | `@lang` 不逃逸 | 見現實問題 #15。帶使用者資料的翻譯一律 `{{ __() }}` |

沒有發現這套設計本身引入的新 XSS 面：綁定層只走 `textContent` / `hidden` / `classList` / `value`，狀態值進不了 HTML 解析器。**但模板層的老問題照樣存在**，而且這次真的中了一次。

---

## 設計缺口（做之前沒想到的）

1. **沒有「送出成功後清狀態」的機制。** 每個模組要自己記得 `scope.clear()`，忘了就是使用者看到舊草稿。應該給一個宣告式出口，例如 `data-state-clear-on="cg:rendered"`。
2. **`permit()` 在事件裡是慣例，不是強制。** 新寫一支事件時直接 `state.scope('xxx')` 也會動，模板就不再是真相。應該提供 `scopeFor(element, action)` 這種唯一入口，讓「照規矩來」比「繞過去」更省事。
3. **動態命名空間沒有寫進文件**，而我在兩個模組裡都用了（`calcA`/`calcB`、`noteForm:{id}`）。冒號與 scope 分隔符撞名的問題也還在。
4. **狀態沒有 schema 也沒有版本。** 模板改了 key 名，舊 key 會留在記憶體裡沒人清（本例被整頁導向掩蓋）。
5. **跨片段的失效通知不存在。** 明細片段顯示的筆記被另一個動作刪掉時，明細不會知道。
6. **除錯只能靠監聽 `cg:state`。** 沒有「現在有哪些 key、分別屬於哪個物件」的檢視。

---

## 結論

這套設計在這個模組上**成立**：宣告式屬性處理了七成的 UI 記憶需求，剩下三成（衍生值、清單、請求時機）落回 CGEvent，分界清楚。授權清單讓「這塊 DOM 能做什麼」看模板就知道，寫的時候確實靠它抓到兩次漏給權限。

真正的摩擦不在狀態層，而在**它與既有機制的接縫**：token 池、query string vs params、分頁的整頁導向、`CGEvent.bind` 與 `bindState` 的順序。這些都不是狀態設計的錯，但都是用它的人會撞到的第一批東西。

優先修的三件：**綁定順序**（#5，已經撞兩次）、**送出後清狀態的宣告式出口**（缺口 1）、**`permit()` 變成唯一入口**（缺口 2）。

---

## 實測記錄

環境：PHP 8.4.20（Windows）+ PostgreSQL 18.6（WSL → Ubuntu → docker，容器
`postgres-18-db`，發佈在 `0.0.0.0:5432`）。**WSL 閒置會自己收掉**，跑之前先
`wsl -- docker ps` 確認容器活著，否則會拿到 `connection refused` 或
`the database system is shutting down`。

靜態檢查：

- `php -l` 全部檔案：通過
- `php artisan route:list --name=note`：六條路由都在
- `php artisan view:cache`：所有 Blade 編譯通過
- `php artisan lang:cache`：`note` group 進了 en 與 zh_TW

打資料庫的檢查（[`tests/Feature/Regression/NoteRegressionTest.php`](../../tests/Feature/Regression/NoteRegressionTest.php)，
跑在測試資料庫）：

```
php artisan test tests/Feature/Regression/NoteRegressionTest.php
```

涵蓋 syncTags 的擁有權與去重、`LIKE` 萬用字元逃逸、封存範圍、五種片段模式
的渲染，以及三條實測撞過的坑（components 模式不自帶選單、results 不含篩選欄、
標題全部逃逸）。目前全部通過。

還沒驗到的：所有前端行為（綁定、debounce、焦點）—— 那需要真的開瀏覽器；
以及只有一個使用者時跳過的跨帳號授權檢查。
