# 圖表（amCharts）

`App\Component\Chart\Chart` 把 amCharts 5 包成 CG 元件。原則跟整個框架一樣：**每個能力都是屬性**。

- PHP 的 fluent API 只是在組一份規格，輸出成根節點的 `data-chart`（JSON）與 `data-chart-*` 屬性。
- 前端只讀屬性，所以 renderBlade 片段、`@linker` 掛載、state 命名空間都不需要額外整合。
- 圖表引擎（約 gzip 80KB）**動態載入**，圖表第一次進入視窗才下載。
- 預設驅動是 amCharts 5，也內建 Chart.js，可自行擴充。

## 最小範例

```blade
@php
    use App\Component\Chart\Chart;
@endphp

{{ Chart::make('sales')
    ->title('營收', '近 90 天')
    ->line()->dateField('date')
    ->series(['revenue' => '營收', 'orders' => '訂單'])
    ->data($rows) }}
```

`$rows` 可以是陣列、Collection、Eloquent 集合、iterable 或 Closure：

```php
$rows = [
    ['date' => '2026-09-01', 'revenue' => 1200, 'orders' => 31],
    ['date' => '2026-09-02', 'revenue' => 1530, 'orders' => 40],
];
```

## 常用能力

```php
use App\Component\Chart\ChartSeries;

Chart::make('budget')
    ->title('每月預算執行', '近兩年')
    ->dateField('month', 'month')
    ->time(['6M', '1Y', 'all'], ['month'])            // 範圍按鈕 + 粒度（本地運算，不打伺服器）
    ->series([
        ChartSeries::make('budget', '預算')->type('column')->color('#94a3b8'),
        ChartSeries::make('actual', '實際')->type('column')->color('#2563eb'),
        ChartSeries::make('rate', '執行率')->type('line')->y2()->smooth()->color('#dc2626'),
    ])
    ->axis(1, '金額', min: 0)->axis(2, '執行率')
    ->numberFormat('#,###')
    ->markLine(200000, '目標', '#dc2626')
    ->markPeriod('2026-06-01', '2026-07-31', '旺季')
    ->cursor('multi')
    ->zoom(x: true, mode: 'select')
    ->scrollbar()
    ->exportable(['png', 'pdf', 'csv', 'xlsx', 'html'], 'budget')
    ->font('Noto Sans TC', 'notosans-tc')              // PDF 內嵌字型才能輸出中文
    ->emptyText('本期沒有資料', '換個日期範圍試試')
    ->data($rows);
```

| 需求 | API |
|---|---|
| 圖表類型 | `line()`、`series` 的 `->type('column')`、`Chart::gantt()` |
| 時間軸與範圍 | `dateField()`、`time()` |
| 雙 Y 軸 | `ChartSeries::y2()` + `axis(2, …)` |
| 參考線 / 區間 | `markLine()` `markBand()` `markDate()` `markPeriod()` |
| 游標 | `cursor('none|cross|horizontal|vertical|segment|multi')` |
| 縮放 | `zoom()` `scrollbar()` |
| 匯出 | `exportable([...])`，含單檔互動 `html` |
| 無資料 | `emptyText()`、`cursorWhenEmpty()` |
| 繪圖方式 | `renderer('canvas')`（大量資料點）/ 預設 svg |

## 從 Linker 載入資料

圖表掛在 Linker 元件上，用 `source()` 指定載入方法：

```blade
{{ Chart::make('sales')
    ->stateless('sales-chart')     // 或 ->linker('alias')（Stateful）
    ->source('load', ['range' => '3M'])
    ->refresh(30)                  // 每 30 秒重抓；分頁隱藏時暫停
    ->line()->dateField('date')
    ->series(['revenue' => '營收']) }}
```

```php
class SalesChartLinker extends LinkerComponent
{
    public static string $alias = 'sales-chart';

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }

    #[Computable(cache: true, seconds: 30)]
    #[Validate(['range' => 'nullable|string|in:1M,3M,1Y,all'])]
    public function load(array $args): LinkerResponse
    {
        return $this->ok(['rows' => Sales::daily($args['range'] ?? '3M')]);
    }
}
```

回傳的 `data` 決定圖表怎麼更新：

| 回傳 | 效果 |
|---|---|
| `['rows' => [...]]` | 取代全部資料 |
| `['append' => [$point]]` | 追加一點；搭配 `->window(200)` 變成滾動視窗 |
| `['zoom' => ['start' => .2, 'end' => .8]]` | 同步縮放到指定範圍 |

```mermaid
sequenceDiagram
    participant C as 圖表（瀏覽器）
    participant L as SalesChartLinker::load
    C->>C: 進入視窗 → 動態載入引擎
    C->>L: source('load', args)
    L-->>C: { rows }
    C->>C: 畫圖
    loop 每 refresh 秒（分頁可見時）
        C->>L: load
        L-->>C: { rows } 或 { append }
    end
    Note over C: 元件移出 DOM 時自動 dispose
```

## 多張圖同步縮放

```php
Chart::make('revenue')->syncZoom('dash')->...;
Chart::make('orders')->syncZoom('dash')->...;
```

同一頁、同瀏覽器的其他分頁都會同步。加 `syncZoom('dash', call: 'saveZoom')` 會經 Linker 把縮放範圍存到伺服器。

## 放在 renderBlade 片段裡

圖表監聽 `cg:rendered`，片段插入後自動初始化，被換掉時自動 dispose。篩選條件改變時用 `render.fragment` 重畫整塊即可，不需要額外的圖表 API。

## 換驅動

```php
Chart::make('sales')->driver('chartjs')->line()->...;
```

同一份規格換一行就能換圖表庫。驅動不支援的能力會**安全降級**並在 console 警告（例如拿掉 Y2）；圖表類型不支援則顯示訊息，不畫錯圖。全站預設在 `config/cg-components.php` 的 `chart.driver`（`CG_CHART_DRIVER`）。

## 原生 amCharts 逃生口

| 需要 | 用 |
|---|---|
| 完整的 amCharts JSON 設定 | `rawConfig([...])` |
| 在元件產生的物件上合併原生 settings | `amchart(['chart' => [...], 'series' => ['revenue' => [...]]])` |
| 需要寫程式的客製 | `->hook('name')` + 前端 `registerChartHook('name', ({ chart, series, root, … }) => …)` |

`hook` 只能引用前端已註冊的名稱 —— **伺服器不能傳送程式碼**，跟動作表同一個原則。

## 純 HTML 也能用

前端只讀屬性，所以不經過 PHP 元件也行：根節點放 `data-chart`（JSON 規格），再用離散的 `data-chart-*` 屬性覆寫個別設定。

```blade
<div data-chart='@json($chart->spec())'
     data-chart-cursor="cross"
     data-chart-zoom="x wheel"
     data-chart-renderer="canvas"></div>

{{-- 工具列按鈕：範圍與匯出 --}}
<button data-chart-range="3M">近 3 月</button>
<button data-chart-export="png">匯出 PNG</button>
```

JSON 規格的格式以 `Chart::spec()` 的輸出為準（前端解析在 `resources/js/chart/spec.js`）。常用的離散屬性：`data-chart-type`、`-cursor`、`-zoom`、`-driver`、`-source`、`-refresh`、`-sync`、`-renderer`、`-legend`、`-axis-tooltips`。

## 安全

色彩只接受 `#hex` / `rgb()`；欄位、群組、方法名稱走白名單 regex；內嵌資料以 `JSON_HEX_*` 編碼；不一致的組合（沒有 series、`refresh` 沒有 `source`、bar 配 Y2…）在渲染期丟例外。

## 授權

amCharts 5 預設為免費授權（圖表左下角顯示 amCharts 標誌）。商業授權請依 amCharts 條款處理。

更多細節（驅動契約、擴充、測試工具）見 repo 的 `docs/Component/chart.md`。
