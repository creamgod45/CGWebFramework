# Chart 元件（amCharts 5）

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

## 能力對照

| 需求 | API | 屬性 |
|---|---|---|
| 局部放大（本地運算） | `zoom()` `scrollbar()` `time()` | `data-chart-zoom="x y wheel"` |
| 多客戶狀態同步 | `syncZoom($group, $call?)` | `data-chart-sync` |
| 標籤（角度／樣式／過密減少） | `ChartSeries::labels()` | spec.series[].labels |
| Y1／Y2 | `ChartSeries::y2()` `axis()` | spec.axes |
| 游標指標 | `cursor()` | `data-chart-cursor` |
| 日期／週期／粒度 | `dateField()` `time()` | `data-chart-range` 按鈕 |
| 匯出 | `exportable()` | `data-chart-export` 按鈕 |
| 動態／定時更新 | `source()` `refresh()` `window()` | `data-chart-source` `data-chart-refresh` |
| 原生 amCharts | `rawConfig()` `amchart()` `hook()` | spec.raw／merge／`data-chart-hook` |
| 樣式與字型 | `theme()` `palette()` `style()` `font()` | `data-chart-theme` |
| 甘特圖 | `Chart::gantt()->tasks()` | spec.gantt |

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

## 原生 amCharts（零學習成本）

- `rawConfig([...])`：JsonParser 格式（見 `node_modules/@amcharts/amcharts5/docs/references/json.md`）。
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

## 已知限制

- 橫向 `bar` 不支援時間軸與 Y2。
- 甘特圖的編輯結果目前只在前端；要回存請用 `hook()` 監聽 `chart.series.data` 後呼叫 Linker。
- `segment`／`multi` 比對面板需要 `dateField` 或 `categoryField` 的 XY 圖。
