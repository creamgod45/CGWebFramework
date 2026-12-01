# 進階篇幅

基礎概念熟了之後，這幾篇處理真實模組會遇到的問題。

| 主題 | 解決什麼 |
|---|---|
| [Table 資料表](./table) | Filament 風格的資料表：Eloquent／Query Builder／Collection／array／Paginator 資料源、篩選、分組、彙總、類 Excel 公式、欄位群組、轉置、cursor 分頁、拖曳排序與 RWD 堆疊；沒有 JavaScript 也能用 |
| [Table：隱藏模板與重複結構](./table-repeat) | 列表只送資料不送 HTML；頁面放一列隱藏模板，Linker 用內建指令 `dom.repeat` 複製出重複結構 |
| [動作監聽與觸發](./triggers) | 什麼事件觸發呼叫、debounce、一個元素多組觸發、確認、重連重抓、監聽 `cg:*` 事件 |
| [圖表（amCharts）](./chart) | `Chart` 元件、從 Linker 載入與更新資料、同步縮放、匯出 |
| [指令操作](./commands) | `make:linker`、`make:linker-action`、`linker:list`、除錯 dump |
| [Action 控管](./actions) | 動作表是能力清單：註冊、型別、新增自訂動作、限制與審查 |
| [時序執行方式](./timing) | 呼叫排隊、rev 與鎖、狀態先於 pipeline、then/catch/always、渲染後的重新掃描順序 |
| [cg-components API 字典](./api/) | 全部元件與核心類別的方法簽名、參數型別、預設值、回傳型別、可用選項值與繼承關係，附方法索引 |

附錄：[屬性速查表](./reference)。
