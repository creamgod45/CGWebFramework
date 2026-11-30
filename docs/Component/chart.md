# Chart 元件（驅動式：預設 amCharts 5，內建 Chart.js，可自行擴充）

`App\Component\Chart\Chart` 把 amCharts 5 包成 CG Component。核心原則：**每個能力都是屬性**。
fluent API 只是在組一份規格，輸出成根節點的 `data-chart`（JSON）與離散 `data-chart-*` 屬性；
前端只讀屬性（`resources/js/chart/spec.js`），所以：

- 純 Blade／手寫 HTML 不用 PHP 元件也能完整使用（離散屬性覆寫 JSON 規格）。
- renderBlade 片段（`cg:rendered`）、`@linker` 掛載（Stateful／Stateless）、state 命名空間不需要額外整合。
- amCharts 引擎（約 270KB gzip 80KB）動態載入，圖表第一次進入視窗才下載。

```php
use App\Component\Chart\Chart;
use App\Component\Chart\ChartSeries;

Chart::make('sales')
    ->line()->dateField('date')
    ->time(['1M', '3M', '1Y', 'all'], ['day', 'week', 'month'])   // 範圍按鈕 + 粒度（本地運算）
    ->series([
        ChartSeries::make('revenue', '營收')->labels(angle: -40, style: 'badge', minGap: 44),
        ChartSeries::make('orders', '訂單')->type('column')->y2(),  // Y2 獨立刻度
    ])
    ->axis(1, '營收', min: 0)->axis(2, '訂單')
    ->cursor('multi')                    // none｜cross｜horizontal｜vertical｜segment｜multi
    ->zoom(x: true, y: false, mode: 'select', wheel: false)
    ->syncZoom('dash')                   // 同頁／同瀏覽器分頁同步；加 call: 'saveZoom' 經 Linker 存到伺服器
    ->scrollbar()
    ->exportable(['png', 'pdf', 'csv', 'json', 'xlsx', 'print'], 'sales')
    ->font('Noto Sans TC', 'notosans-tc')   // PDF 內嵌字型才能輸出中文
    ->data($rows);
```

## 常用情境（不用記 amCharts JSON）

```php
Chart::make('sales')
    ->title('營收', '近 90 天')                       // 可見標題＋副標
    ->line()->dateField('date')
    ->series(['revenue' => '營收', 'orders' => '訂單']) // 欄位 => 名稱；要顏色／Y2／標籤再用 ChartSeries
    ->data($orders->get())                            // 陣列、Collection、Eloquent 集合、iterable、Closure
    ->numberFormat('#,###')                           // 全圖數字格式
    ->markLine(1600, '目標', '#dc2626')               // 水平參考線（橫向 bar 為垂直線）
    ->markBand(1000, 1400, '正常範圍', '#16a34a')     // 數值區間底色
    ->markDate('2026-03-01', '改版')                  // 時間軸垂直標記（需 dateField）
    ->markPeriod('2026-04-01', '2026-04-07', '促銷')  // 時間區間底色
    ->emptyText('本月沒有訂單', '換個日期範圍試試');   // 沒資料時的文字（可省略）
```

**無資料**：沒有任何可畫的資料（沒有列，或所有序列的值都是 null／空字串）時，圖上會顯示「無資料」
（`__('No data')`，zh_TW 已翻譯）。有 `source()` 的圖表在第一次載入完成前不顯示，避免閃一下；
之後 `refresh()`／`setRows`／`append` 讓資料變多或變空，提示會自動切換。純 HTML 要自己放一個
`<div data-chart-empty hidden>…</div>` 即可，甘特圖與 `rawConfig` 不套用。

沒有資料時**游標預設隱藏**（否則 Y 軸會出現 NaN、X 軸出現空的指標）。想保留就加 `->cursorWhenEmpty()`，
純 HTML 用 `data-chart-empty-cursor="true"`；資料進來後游標會自動恢復。

**amCharts 原生 UI**：每個元件各自開關，預設與 amCharts 相同（顯示）。全站預設在 `config/cg-components.php` 的 `chart.driver_options.amcharts`，單張圖可覆寫：

| 元件 | config 鍵（環境變數） | 單張圖 | 純 HTML |
| --- | --- | --- | --- |
| 藍色還原縮放按鈕 | `zoomOutButton`（`CG_CHART_AMCHARTS_ZOOM_OUT_BUTTON`） | `->zoomOutButton(false)` | `data-chart-zoom-out-button="false"` |
| 水平軸游標值標籤 | `xAxisTooltip`（`CG_CHART_AMCHARTS_X_AXIS_TOOLTIP`） | `->axisTooltips(x: false)` | `data-chart-axis-tooltips="y"` |
| 垂直軸游標值標籤 | `yAxisTooltip`（`CG_CHART_AMCHARTS_Y_AXIS_TOOLTIP`） | `->axisTooltips(y: false)` | `data-chart-axis-tooltips="x"` |

`data-chart-axis-tooltips` 接受 `x`／`y`／`xy`／`none`。工具列的「Reset zoom」不受影響。

**繪圖方式（renderer）**：`renderer` 鍵（`CG_CHART_AMCHARTS_RENDERER`）、單張圖 `->renderer('canvas')`、純 HTML `data-chart-renderer="canvas"`。預設 svg。

| | canvas | svg（預設） |
| --- | --- | --- |
| 適合 | 大量資料點、即時更新、柱子很多 | 一般儀表板、需要列印或縮放都銳利 |
| 點擊判斷 | 讀隱形 canvas 顏色（防指紋雜訊時自動容錯） | 幾何計算，不受防指紋雜訊影響 |
| 效能 | 成本主要看畫面大小，點數多時較穩 | 每個圖形一個 DOM 元素，點數多（數千以上）會變慢 |

外觀、互動、匯出兩者相同；只有 `DST_OVER`／`SRC_ATOP`／`XOR` 混色模式限 canvas。

## 能力對照

| 需求 | API | 屬性 |
|---|---|---|
| 局部放大（本地運算） | `zoom()` `scrollbar()` `time()` | `data-chart-zoom="x y wheel"` |
| 多客戶狀態同步 | `syncZoom($group, $call?)` | `data-chart-sync` |
| 標籤（角度／樣式／過密減少） | `ChartSeries::labels()` | spec.series[].labels |
| Y1／Y2 | `ChartSeries::y2()` `axis()` | spec.axes |
| 游標指標 | `cursor()` | `data-chart-cursor` |
| 圖例顯示游標所在點的數值（能力 `legend:values`，目前 amCharts） | `legendValues()` | `data-chart-legend-values="true"` |
| 日期／週期／粒度 | `dateField()` `time()` | `data-chart-range` 按鈕 |
| 匯出 | `exportable()` | `data-chart-export` 按鈕 |
| 單檔互動 HTML 匯出（能力 `export:html`，目前 amCharts） | `exportable([..., 'html'])` | `data-chart-export="html"` |
| 動態／定時更新 | `source()` `refresh()` `window()` | `data-chart-source` `data-chart-refresh` |
| 驅動 | `driver()` `driverOptions()` `native()` `requireSupport()` | `data-chart-driver` `spec.driverOptions` |
| 原生 amCharts | `rawConfig()` `amchart()` `hook()` | `driverOptions.amcharts.raw／merge`、`data-chart-hook` |
| 無資料／標題 | `emptyText()` `title()` `cursorWhenEmpty()` | `[data-chart-empty]` `data-chart-empty-cursor` |
| 參考線／區間 | `markLine()` `markBand()` `markDate()` `markPeriod()` | spec.marks |
| 樣式與字型 | `theme()` `palette()` `style()` `font()` | `data-chart-theme` |
| 甘特圖 | `Chart::gantt()->tasks()` | spec.gantt |

### 單檔互動 HTML（`html`）

SVG／PNG／PDF 都是匯出當下的靜態畫面。`html` 會下載一個單獨的 `.html`，裡面內嵌圖表引擎（約 760 KB，gzip 約 200 KB）、
規格與**目前**的資料列；離線雙擊打開仍可 tooltip、圖例數值、縮放、捲軸、點圖例切換序列，並保留 `time()` 的範圍按鈕。

- 引擎入口 `resources/js/chart/drivers/amcharts/standalone.js`，由 Vite 以 `?worker&url` 打包成一支 classic script（`npm run build` 時一併產出）；
  dev server 下沒有打包好的版本，會顯示匯出失敗訊息。
- 不帶原頁面才有的東西：`source()`／`refresh()`／`syncZoom()`／`hook()`、匯出選單、粒度切換。
- `rawConfig()`（`type: raw`）需要 amCharts json 外掛（會連帶打包所有圖表類型與 pdfmake），單檔引擎不含，無法匯出成 HTML。

## 動態更新與 Linker

`source('load')` 指向掛載在同一元件上的 Linker 方法（`->linker('alias')` 或 `->stateless('alias')`）：

```php
#[Computable]
#[Validate(['range' => 'nullable|string'])]
public function load(array $args): LinkerResponse
{
    return $this->ok(['rows' => $rows]);            // 取代資料
    // return $this->ok(['append' => [$point]]);    // 追加（搭配 ->window(200) 滾動視窗）
    // return $this->ok(['zoom' => ['start' => .2, 'end' => .8]]);  // 其他客戶端同步縮放
}
```

`refresh()` 在分頁隱藏時暫停；元件移出 DOM 時自動 dispose。

## 驅動與擴充（框架標準介面）

規格是中立的，畫圖由「驅動」負責。同一份規格換一行就能換圖表庫：

```php
Chart::make('sales')->driver('chartjs')->line()->dateField('date')->series([...]);
```

預設驅動在 `config/cg-components.php` 的 `chart.driver`（`CG_CHART_DRIVER`）。純 HTML 用 `data-chart-driver="chartjs"`。

**分層**：規格（`spec.js`／`Chart::spec()`）→ 綁定（`index.js`：Linker、同步、工具列）→ 驅動（`drivers/*`）。綁定層只認識 controller，不認識任何圖表庫。

**能力（capabilities）**：驅動宣告自己支援什麼（`type:line`、`zoom`、`axes:y2`、`export:png`…，完整詞彙見 `ChartCapabilities::KNOWN`）。
規格需要的能力由 `ChartCapabilities::required()` 推導（JS 的 `requiredCapabilities()` 同一套規則，兩邊用 `tests/Fixtures/chart-capabilities.json` 驗證）。驅動沒有的能力：

- 前端：安全降級（拿掉 Y2、改 `cursor: cross`、移除不支援的匯出格式…）並在 console 警告；圖表**類型**不支援則顯示訊息而不畫錯圖。
- 伺服器：`$chart->unsupported()` 列出缺少的能力；`->requireSupport()` 直接丟例外。

**中立語法**：數字格式用 `#,###.##`／`#.#%`／`$#,###`；tooltip 用 `{name} {category} {date} {value}`；各驅動自行轉譯。
驅動專屬的東西放 `driverOptions('<driver>', [...])`（`amcharts`：`raw`／`merge`／`zoomOutButton`／`xAxisTooltip`／`yAxisTooltip`；`chartjs`：`merge`）。各驅動的全站預設放在 config `chart.driver_options.<driver>`，自訂驅動繼承 `ManifestDriver` 就自動讀取，不會污染通用規格，也不會被套到別的驅動。`native([...])` 是「目前驅動的原生設定」捷徑。

### 寫自己的驅動（以 ECharts 為例）

1. `resources/js/chart/drivers/echarts/driver.json`：`{ "name": "echarts", "capabilities": ["type:line", "zoom", "export:png"] }`（前後端共用的單一事實來源）。
2. 前端 `engine.js` 輸出 `mount(element, spec, rows, ctx)`，回傳 controller（必要：`range` `applyRange` `setRows` `hasData` `dispose`；選用：`appendRows` `preset` `resetZoom` `granularity` `exportAs`，缺的由 `adaptController()` 補安全預設）。
   `ctx` 有 `hook`、`onRange(range)`、`options`（`driverOptions.echarts`）、`warn()`。複製 `drivers/chartjs/engine.js` 當起點。
3. 註冊：`registerChartDriver({ ...manifest, load: () => import('./engine.js') })`。
4. PHP：繼承 `ManifestDriver` 回傳 manifest 路徑，再在任何 Service Provider 呼叫 `ChartDrivers::register('echarts', EChartsDriver::class)`（Facade `App\Component\Chart\Facades\ChartDrivers`；或填 `config('cg-components.chart.drivers')`）。

### 註冊規則

- **在哪裡呼叫都可以**：PHP 的 `ChartDrivers::register()` 只把定義排進佇列，第一次用到驅動時才統一套用，所以哪個 Service Provider、`register()` 或 `boot()` 都行，先後順序不影響結果；JS 的圖表啟動時若驅動還沒註冊，會等最多 3 秒（`waitForChartDriver()`），驅動可以由較晚載入的模組註冊。
- **同名不會被默默覆蓋**：重複 `register` 會丟例外，PHP 訊息列出兩處註冊的檔案與行號。要覆蓋（例如換掉內建 amcharts）必須明確寫 `ChartDrivers::replace('amcharts', …)` 或 `registerChartDriver(descriptor, { replace: true })`。
- **套用順序**：內建（amcharts、chartjs）→ `config('cg-components.chart.drivers')`（視為明確覆蓋）→ Facade 佇列。`ChartDrivers::origin('echarts')` 可查某個驅動是在哪裡註冊的。
- 驅動可以給類別名稱、實例或回傳實例的 Closure；名稱必須與驅動的 `name()` 一致。

### 擴充點

| 想做的事 | 用 |
| --- | --- |
| 加一個自己的 fluent 方法 | `Chart::macro('revenue', fn () => $this->line()->…)`、`ChartSeries::macro()` |
| 一組設定重複使用 | `Chart::definePreset('dashboard', fn (Chart $c) => …)` → `->preset('dashboard')` |
| 條件式設定 | `->when($cond, fn …)`／`->unless()` |
| 改最終規格 | `->tapSpec(fn (array $spec) => …)` |
| 新驅動 | `ChartDrivers::register()` + `registerChartDriver()` |
| 前端逃生口 | `registerChartHook()`／`->hook()` |

### 測試

- PHP：`ChartAssert::for($chartOrHtml)->driver('chartjs')->type('column')->hasSeries('v', axis: 2)->requires('axes:y2')->supportedByDriver()`；`ChartDriverContract::violations($driver)` 為空代表符合標準介面。
- JS（沒有測試框架相依，瀏覽器 console 也能跑）：`runDriverContract(descriptor, { makeElement })` 對任何驅動跑同一套契約；`drivers/memory` 是不畫圖的測試替身，搭配 `assertChart(controller).type('line').rows(3).called('applyRange')`。
- 內建 amCharts 與 Chart.js 都在真實瀏覽器（Chrome）通過契約。

## 原生 amCharts（零學習成本）

- `rawConfig([...])`（等同 `driverOptions('amcharts', ['raw' => …])`）：JsonParser 格式（見 `node_modules/@amcharts/amcharts5/docs/references/json.md`）。
  config 的 `refs` 中名為 `data` 的那組由元件資料列取代；工具列、匯出、縮放同步仍由元件負責。
- `amchart(['chart' => [...], 'xAxis' => [...], 'yAxis' => [...], 'yAxis2' => [...], 'cursor' => [...], 'series' => ['revenue' => [...]]])`：
  把原生 settings 合併進元件產生的物件。`{"type":"Color","value":"#f00"}` / `{"type":"Percent","value":50}` 會還原成 amCharts 物件。
- `hook('name')` + 前端 `registerChartHook('name', ({ am5, am5xy, root, chart, series, axes, cursor, spec, element }) => …)`：
  需要寫程式的客製。伺服器只能引用名稱，不能傳送程式碼。

## 安全與驗證

色彩只接受 `#hex`／`rgb()`；欄位、群組、方法名稱走白名單 regex；內嵌資料以 `JSON_HEX_*` 編碼；
不一致的組合（沒有 series、refresh 沒有 source、bar 配 Y2…）在渲染期丟 `InvalidArgumentException`。

## 授權

amCharts 5 預設為免費授權（圖表左下角顯示 amCharts 標誌）。商業授權請依 amCharts 條款處理。

## 疑難排解：原生按鈕／滑桿／圖例點不到

amCharts 用一張看不見的 canvas 判斷點到哪個物件（每個物件一個顏色，讀回像素查表）。
部分瀏覽器設定或隱私外掛會在 canvas 讀取時加入防指紋雜訊，顏色差 1 就查不到，
結果是拖曳縮放與游標正常、但滑桿把手、還原縮放按鈕、圖例全部點不到。

amCharts 驅動會在掛載時偵測這種雜訊，偵測到才改用「誤差 3 階以內最接近的顏色」查表
（`resources/js/chart/drivers/amcharts/hitTesting.js`；amCharts 的命中顏色彼此至少差 16 階，不會點錯），
並在 console 顯示一次 `已啟用命中判斷容錯`。沒有雜訊的瀏覽器完全不改 amCharts 的行為。

## 已知限制

- 橫向 `bar` 不支援時間軸與 Y2。
- Chart.js 驅動目前不支援：gantt／raw、scrollbar、marks、granularity、labels、svg／pdf／xlsx／print／html 匯出（會降級並警告，見上方「驅動與擴充」）。
- 甘特圖的編輯結果目前只在前端；要回存請用 `hook()` 監聽 `chart.series.data` 後呼叫 Linker。
- `segment`／`multi` 比對面板需要 `dateField` 或 `categoryField` 的 XY 圖。
