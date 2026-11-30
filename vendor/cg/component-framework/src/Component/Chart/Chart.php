<?php

namespace Cg\ComponentFramework\Component\Chart;

use Cg\ComponentFramework\Component\Chart\Contracts\ChartDriver;
use Cg\ComponentFramework\Component\Component;
use Carbon\CarbonInterface;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\Macroable;
use InvalidArgumentException;

/**
 * 圖表元件。繪圖由「驅動」負責（預設 amCharts 5，內建 Chart.js，可自行擴充；見 ChartDriver）。
 *
 * 擴充：Macroable（Chart::macro()）、Conditionable（when／unless）、命名預設（Chart::preset()）、
 * 單一實例的 tapSpec()，以及 ChartDrivers::register()（Facade）註冊整個新驅動。
 *
 * 設計原則：每個能力都是「屬性」。fluent API 只是在組一份規格，最後輸出成
 * 根節點的 data-chart（JSON）與離散 data-chart-* 屬性；前端只讀屬性，
 * 所以它跟 renderBlade 片段、@linker 掛載（Stateful／Stateless）、state
 * 命名空間都不需要特別整合，也能在純 Blade／手寫 HTML 使用。
 *
 *   Chart::make('sales')
 *       ->line()->dateField('date')
 *       ->series([
 *           ChartSeries::make('revenue', '營收')->labels(angle: -45),
 *           ChartSeries::make('margin', '毛利率')->y2()->type('line'),
 *       ])
 *       ->data($rows)
 *       ->cursor('multi')->syncZoom('dash')
 *       ->exportable()
 *       ->stateless('sales-chart')->source('load');
 */
class Chart extends Component
{
    use Conditionable;
    use Macroable;

    public const TYPES = ['line', 'area', 'step', 'column', 'bar', 'scatter', 'pie', 'donut', 'gantt', 'raw'];

    public const CURSORS = ['none', 'cross', 'horizontal', 'vertical', 'segment', 'multi'];

    public const THEMES = ['animated', 'dark', 'responsive', 'micro', 'kelly', 'moonrise', 'spirited', 'frozen', 'dataviz'];

    public const EXPORT_FORMATS = ['png', 'jpg', 'svg', 'pdf', 'csv', 'json', 'xlsx', 'print', 'html'];

    public const RANGES = ['1D', '1W', '1M', '3M', '6M', '1Y', 'YTD', 'all'];

    public const TIME_UNITS = ['millisecond', 'second', 'minute', 'hour', 'day', 'week', 'month', 'year'];

    public const DURATION_UNITS = ['year', 'month', 'week', 'day', 'hour', 'minute', 'second'];

    protected string $view = 'cg-component::Chart.ChartView';

    protected string $type = 'line';

    protected string $label = '圖表';

    protected string $height = '420px';

    protected ?string $categoryField = null;

    protected ?string $dateField = null;

    /** @var list<ChartSeries> */
    protected array $series = [];

    /** @var array<int, array<string, mixed>> */
    protected array $axes = [];

    /** @var array<int, array<string, mixed>>|Closure */
    protected array|Closure $rows = [];

    protected ?string $title = null;

    protected ?string $subtitle = null;

    protected ?string $emptyText = null;

    protected ?string $emptyHint = null;

    protected ?string $numberFormat = null;

    /** @var list<array<string, mixed>> */
    protected array $marks = [];

    /** @var array<string, mixed>|null */
    protected ?array $time = null;

    protected string $cursor = 'cross';

    protected bool $emptyCursor = false;

    /** @var array<string, mixed> */
    protected array $zoom = ['x' => true, 'y' => false, 'mode' => 'select', 'wheel' => false];

    protected ?string $sync = null;

    protected ?string $syncCall = null;

    /** @var array{x: bool, y: bool} */
    protected array $scrollbar = ['x' => false, 'y' => false];

    protected bool $legend = true;

    protected bool $legendValues = false;

    /** @var array{formats: list<string>, filename: string, font?: string}|null */
    protected ?array $export = null;

    protected int $refreshSeconds = 0;

    protected int $windowSize = 0;

    protected ?string $source = null;

    /** @var array<string, mixed> */
    protected array $sourceArgs = [];

    protected string $theme = 'animated';

    /** @var list<string> */
    protected array $palette = [];

    /** @var array<string, mixed> */
    protected array $style = [];

    protected ?string $hook = null;

    protected ?string $driver = null;

    /** @var array<string, array<string, mixed>> 以驅動名稱分組：['amcharts' => ['raw' => …], 'chartjs' => […]] */
    protected array $driverOptions = [];

    /** @var list<Closure(array<string, mixed>): array<string, mixed>> */
    protected array $specTaps = [];

    /** @var array<string, Closure(static): mixed> */
    protected static array $presets = [];

    /** @var array<string, mixed> */
    protected array $gantt = [];

    /** @var list<array<string, mixed>> */
    protected array $tasks = [];

    final protected function __construct(string $name)
    {
        $this->key($name);
    }

    public static function make(string $name): static
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $name)) {
            throw new InvalidArgumentException("Chart name 不合法 [{$name}]。");
        }

        return new static($name);
    }

    /** 甘特圖入口：自動建立任務階層、進度、相依連線。 */
    public static function gantt(string $name): static
    {
        return static::make($name)->type('gantt');
    }

    /* 型態 ------------------------------------------------------------- */

    public function type(string $type): static
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Chart type 只接受 '.implode('、', self::TYPES).'。');
        }

        $this->type = $type;

        return $this;
    }

    public function line(): static
    {
        return $this->type('line');
    }

    public function area(): static
    {
        return $this->type('area');
    }

    public function step(): static
    {
        return $this->type('step');
    }

    public function column(): static
    {
        return $this->type('column');
    }

    public function bar(): static
    {
        return $this->type('bar');
    }

    public function scatter(): static
    {
        return $this->type('scatter');
    }

    public function pie(): static
    {
        return $this->type('pie');
    }

    public function donut(): static
    {
        return $this->type('donut');
    }

    public function label(string $label): static
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('Chart accessible label 不可為空。');
        }

        $this->label = $label;

        return $this;
    }

    public function height(string $height): static
    {
        if (! preg_match('/^\d{2,4}(px|vh|rem)$/', $height)) {
            throw new InvalidArgumentException('Chart height 必須是 px、vh 或 rem，例如 420px。');
        }

        $this->height = $height;

        return $this;
    }

    /* 資料 ------------------------------------------------------------- */

    public function categoryField(string $field): static
    {
        $this->categoryField = $this->field($field);

        return $this;
    }

    /** 以時間軸呈現。日期欄位的值可以是 Carbon／字串／毫秒時間戳，輸出時統一轉毫秒。 */
    public function dateField(string $field, string $unit = 'day', int $count = 1): static
    {
        if (! in_array($unit, self::TIME_UNITS, true) || $count < 1) {
            throw new InvalidArgumentException('Chart 時間粒度不合法。');
        }

        $this->dateField = $this->field($field);
        $this->time ??= [];
        $this->time['unit'] = $unit;
        $this->time['count'] = $count;

        return $this;
    }

    /**
     * 序列。除了 ChartSeries，也接受簡寫：
     *   ->series(['revenue' => '營收', 'orders' => '訂單'])   欄位 => 顯示名稱
     *   ->series(['revenue', 'orders'])                        只給欄位（名稱同欄位）
     * 要設定顏色、Y2、標籤等再用 ChartSeries::make()。
     *
     * @param  array<int|string, mixed>  $series
     */
    public function series(array $series): static
    {
        $series = array_map(static function (mixed $item, int|string $key): ChartSeries {
            if ($item instanceof ChartSeries) {
                return $item;
            }

            if (is_string($item)) {
                return is_string($key) ? ChartSeries::make($key, $item) : ChartSeries::make($item);
            }

            throw new InvalidArgumentException('Chart series 只接受 ChartSeries 或字串。');
        }, $series, array_keys($series));

        $keys = [];

        foreach ($series as $item) {
            if (in_array($item->key(), $keys, true)) {
                throw new InvalidArgumentException("Chart series key 重複 [{$item->key()}]。");
            }

            $keys[] = $item->key();
        }

        $this->series = $series;

        return $this;
    }

    /**
     * 資料列。接受陣列、Collection／Arrayable（含 Eloquent 集合）、任何 iterable，
     * 或 Closure（渲染時才呼叫）。每列可以是陣列或物件／Model。
     *
     * @param  iterable<int, mixed>|Arrayable<int, mixed>|Closure  $rows
     */
    public function data(iterable|Arrayable|Closure $rows): static
    {
        $this->rows = match (true) {
            $rows instanceof Closure => $rows,
            $rows instanceof Arrayable => $rows->toArray(),
            is_array($rows) => $rows,
            default => iterator_to_array($rows, false),
        };

        return $this;
    }

    /** 圖表上方的可見標題（accessible label 另用 label()）。 */
    public function title(string $title, ?string $subtitle = null): static
    {
        if (trim($title) === '') {
            throw new InvalidArgumentException('Chart title 不可為空。');
        }

        $this->title = $title;
        $this->subtitle = $subtitle;

        return $this;
    }

    /**
     * 沒有可畫資料時顯示的文字（預設「無資料」）。
     * 資料來自 source() 時，第一次載入完成前不會顯示。
     */
    public function emptyText(string $text, ?string $hint = null): static
    {
        if (trim($text) === '') {
            throw new InvalidArgumentException('Chart emptyText 不可為空。');
        }

        $this->emptyText = $text;
        $this->emptyHint = $hint;

        return $this;
    }

    /** 全圖數字格式（中立語法，例如 "#,###.##"、"#.#%"、"$#,###"；各驅動自行轉譯）；個別軸用 axis(format:) 覆寫。 */
    public function numberFormat(string $format): static
    {
        if (! preg_match('/^[#0,.\s%$¥€£a-zA-Z\x{4e00}-\x{9fff}\[\]\/-]{1,40}$/u', $format)) {
            throw new InvalidArgumentException('Chart numberFormat 含有不合法字元。');
        }

        $this->numberFormat = $format;

        return $this;
    }

    /* 標記（參考線／區間） ------------------------------------------------ */

    /** 水平參考線（目標值、警戒線）。橫向 bar 時是垂直線。 */
    public function markLine(int|float $value, ?string $label = null, ?string $color = null, int $axis = 1, bool $dashed = true): static
    {
        return $this->mark('line', ['value' => $value, 'axis' => $this->markAxis($axis)], $label, $color, $dashed);
    }

    /** 數值區間底色（正常範圍、目標帶）。 */
    public function markBand(int|float $from, int|float $to, ?string $label = null, ?string $color = null, int $axis = 1): static
    {
        if ($from >= $to) {
            throw new InvalidArgumentException('Chart markBand from 必須小於 to。');
        }

        return $this->mark('band', ['from' => $from, 'to' => $to, 'axis' => $this->markAxis($axis)], $label, $color);
    }

    /** 時間軸上的垂直標記線（發佈日、事件）。需要 dateField()。 */
    public function markDate(mixed $date, ?string $label = null, ?string $color = null, bool $dashed = true): static
    {
        return $this->mark('date', ['value' => $this->timestamp($date)], $label, $color, $dashed);
    }

    /** 時間區間底色（活動期間、維護時段）。需要 dateField()。 */
    public function markPeriod(mixed $from, mixed $to, ?string $label = null, ?string $color = null): static
    {
        $start = $this->timestamp($from);
        $end = $this->timestamp($to);

        if ($start >= $end) {
            throw new InvalidArgumentException('Chart markPeriod from 必須早於 to。');
        }

        return $this->mark('period', ['from' => $start, 'to' => $end], $label, $color);
    }

    /** @param  array<string, mixed>  $target */
    private function mark(string $kind, array $target, ?string $label, ?string $color, ?bool $dashed = null): static
    {
        if ($label !== null && (trim($label) === '' || mb_strlen($label) > 60)) {
            throw new InvalidArgumentException('Chart mark label 需為 1–60 字。');
        }

        $this->marks[] = array_filter([
            'kind' => $kind,
            'label' => $label,
            'color' => $color === null ? null : self::assertColor($color, 'Chart mark color'),
            'dashed' => $dashed === false ? false : null,
        ] + $target, static fn (mixed $value): bool => $value !== null);

        return $this;
    }

    private function markAxis(int $axis): int
    {
        if (! in_array($axis, [1, 2], true)) {
            throw new InvalidArgumentException('Chart mark axis 只能是 1 或 2。');
        }

        return $axis;
    }

    /** Y1／Y2 軸：標題、範圍、數字格式（amCharts 格式字串，例如 "#,###.0"）。 */
    public function axis(int $axis, ?string $title = null, int|float|null $min = null, int|float|null $max = null, ?string $format = null, bool $logarithmic = false): static
    {
        if (! in_array($axis, [1, 2], true)) {
            throw new InvalidArgumentException('Chart axis 只能是 1 或 2。');
        }

        if ($min !== null && $max !== null && $min >= $max) {
            throw new InvalidArgumentException('Chart axis min 必須小於 max。');
        }

        $this->axes[$axis] = array_filter(
            compact('title', 'min', 'max', 'format') + ['logarithmic' => $logarithmic ?: null],
            static fn (mixed $value): bool => $value !== null,
        );

        return $this;
    }

    /**
     * 時間導覽：預設範圍按鈕與資料彙總粒度（本地運算，不打伺服器）。
     *
     * @param  list<string>  $ranges  1D 1W 1M 3M 6M 1Y YTD all
     * @param  list<string>  $granularity  day week month year…（彙總後的資料粒度）
     */
    public function time(array $ranges = ['1M', '3M', '6M', '1Y', 'all'], array $granularity = []): static
    {
        foreach ($ranges as $range) {
            if (! in_array($range, self::RANGES, true)) {
                throw new InvalidArgumentException("Chart 不支援的範圍 [{$range}]。");
            }
        }

        foreach ($granularity as $unit) {
            if (! in_array($unit, self::TIME_UNITS, true)) {
                throw new InvalidArgumentException("Chart 不支援的粒度 [{$unit}]。");
            }
        }

        $this->time = ($this->time ?? ['unit' => 'day', 'count' => 1]) + [];
        $this->time['ranges'] = $ranges;
        $this->time['granularity'] = $granularity;

        return $this;
    }

    /* 互動 ------------------------------------------------------------- */

    /**
     * none｜cross｜horizontal｜vertical｜segment（區段比對面板）｜multi（多點指標＋區段比對）
     */
    public function cursor(string $mode): static
    {
        if (! in_array($mode, self::CURSORS, true)) {
            throw new InvalidArgumentException('Chart cursor 只接受 '.implode('、', self::CURSORS).'。');
        }

        $this->cursor = $mode;

        return $this;
    }

    /**
     * 沒有資料時是否仍顯示游標。預設 false：沒資料的圖游標只會出現 NaN 與空白指標，所以隱藏。
     */
    public function cursorWhenEmpty(bool $show = true): static
    {
        $this->emptyCursor = $show;

        return $this;
    }

    /**
     * 【amCharts 專屬】藍色圓形還原縮放按鈕。全站預設見
     * config('cg-components.chart.driver_options.amcharts.zoomOutButton')；這裡覆寫單張圖。
     */
    public function zoomOutButton(bool $show = true): static
    {
        return $this->driverOptions('amcharts', ['zoomOutButton' => $show]);
    }

    /**
     * 【amCharts 專屬】游標在水平軸（x）／垂直軸（y）上的值標籤，各自獨立。
     * 全站預設見 config('cg-components.chart.driver_options.amcharts')。
     */
    public function axisTooltips(bool $x = true, bool $y = true): static
    {
        return $this->driverOptions('amcharts', ['xAxisTooltip' => $x, 'yAxisTooltip' => $y]);
    }

    /**
     * 【amCharts 專屬】繪圖方式：canvas（預設；大量資料、即時更新較快）或 svg
     * （向量、列印銳利，點擊判斷不讀像素，不受瀏覽器防指紋雜訊影響）。
     * 全站預設見 config('cg-components.chart.driver_options.amcharts.renderer')。
     */
    public function renderer(string $renderer): static
    {
        if (! in_array($renderer, Drivers\AmChartsDriver::RENDERERS, true)) {
            throw new InvalidArgumentException('Chart renderer 只接受 canvas 或 svg。');
        }

        return $this->driverOptions('amcharts', ['renderer' => $renderer]);
    }

    /**
     * 縮放：select＝拖曳框選放大、pan＝拖曳平移。滾輪縮放預設關閉（避免捲動頁面時
     * 被圖表劫持），要開請傳 wheel: true。
     */
    public function zoom(bool $x = true, bool $y = false, string $mode = 'select', bool $wheel = false): static
    {
        if (! in_array($mode, ['select', 'pan'], true)) {
            throw new InvalidArgumentException('Chart zoom mode 只接受 select 或 pan。');
        }

        $this->zoom = compact('x', 'y', 'mode', 'wheel');

        return $this;
    }

    public function withoutZoom(): static
    {
        $this->zoom = ['x' => false, 'y' => false, 'mode' => 'select', 'wheel' => false];

        return $this;
    }

    /**
     * 縮放範圍同步。同一頁、同一瀏覽器的其他分頁（BroadcastChannel）皆共用 group；
     * 給 $call 時，範圍也會經 Linker 方法存到伺服器，其他客戶端靠 refresh() 輪詢套用。
     */
    public function syncZoom(string $group, ?string $call = null): static
    {
        $this->sync = $this->token($group, 'Chart sync group');
        $this->syncCall = $call === null ? null : $this->token($call, 'Chart sync call');

        return $this;
    }

    public function scrollbar(bool $x = true, bool $y = false): static
    {
        $this->scrollbar = compact('x', 'y');

        return $this;
    }

    public function legend(bool $condition = true): static
    {
        $this->legend = $condition;

        return $this;
    }

    /**
     * 圖例跟著游標顯示該點每個序列的數值（數字格式依序列所在軸的 format）。
     * 需要游標（cursor 不是 none）；會一併開啟圖例。驅動不支援時只顯示名稱。
     */
    public function legendValues(bool $show = true): static
    {
        $this->legendValues = $show;

        if ($show) {
            $this->legend = true;
        }

        return $this;
    }

    /**
     * 匯出：圖片（png/jpg/svg）、PDF、資料（csv/json/xlsx）、列印、
     * html＝單檔互動 HTML（離線打開仍可 tooltip、縮放、切換序列；需要驅動支援 export:html）。
     *
     * @param  list<string>|null  $formats  null＝全部
     */
    public function exportable(?array $formats = null, ?string $filename = null): static
    {
        $formats ??= ['png', 'jpg', 'svg', 'pdf', 'csv', 'json', 'xlsx', 'print', 'html'];

        foreach ($formats as $format) {
            if (! in_array($format, self::EXPORT_FORMATS, true)) {
                throw new InvalidArgumentException("Chart 不支援的匯出格式 [{$format}]。");
            }
        }

        $this->export = [
            'formats' => $formats,
            'filename' => preg_replace('/[^A-Za-z0-9_.-]+/', '-', $filename ?? ($this->key() ?? 'chart')) ?? 'chart',
        ];

        return $this;
    }

    /* 動態更新 --------------------------------------------------------- */

    /**
     * 資料來源：掛載的 Linker（->linker()／->stateless()）上的方法。
     * 方法回 ok(['rows' => [...]]) 取代資料，ok(['append' => [...]]) 追加。
     *
     * @param  array<string, mixed>  $args
     */
    public function source(string $method, array $args = []): static
    {
        $this->source = $this->token($method, 'Chart source method');
        $this->sourceArgs = $args;

        return $this;
    }

    /** 每 N 秒重新呼叫 source；分頁隱藏時暫停。 */
    public function refresh(int $seconds): static
    {
        if ($seconds < 1 || $seconds > 86400) {
            throw new InvalidArgumentException('Chart refresh 必須介於 1 到 86400 秒。');
        }

        $this->refreshSeconds = $seconds;

        return $this;
    }

    /** 滾動視窗：追加資料時只保留最後 N 筆。 */
    public function window(int $points): static
    {
        if ($points < 2) {
            throw new InvalidArgumentException('Chart window 至少 2 筆。');
        }

        $this->windowSize = $points;

        return $this;
    }

    /* 外觀 ------------------------------------------------------------- */

    public function theme(string $theme): static
    {
        if (! in_array($theme, self::THEMES, true)) {
            throw new InvalidArgumentException('Chart theme 只接受 '.implode('、', self::THEMES).'。');
        }

        $this->theme = $theme;

        return $this;
    }

    /** @param  list<string>  $colors  十六進位色碼，依序套用到序列／切片。 */
    public function palette(array $colors): static
    {
        $this->palette = array_map(
            fn (string $color): string => self::assertColor($color, 'Chart palette'),
            $colors,
        );

        return $this;
    }

    /**
     * 完整樣式：fontFamily fontSize textColor gridColor background
     * lineWidth areaOpacity columnRadius columnGap strokeColor tooltipFill。
     *
     * @param  array<string, string|int|float>  $style
     */
    public function style(array $style): static
    {
        $allowed = ['fontFamily', 'fontSize', 'textColor', 'gridColor', 'background', 'lineWidth',
            'areaOpacity', 'columnRadius', 'columnGap', 'strokeColor', 'tooltipFill'];

        foreach ($style as $key => $value) {
            if (! in_array($key, $allowed, true)) {
                throw new InvalidArgumentException("Chart style 不支援 [{$key}]。");
            }

            if (in_array($key, ['textColor', 'gridColor', 'background', 'strokeColor', 'tooltipFill'], true)) {
                self::assertColor((string) $value, "Chart style {$key}");
            }

            if ($key === 'fontFamily' && ! preg_match('/^[\p{L}\p{N} ,\'"-]{1,120}$/u', (string) $value)) {
                throw new InvalidArgumentException('Chart style fontFamily 含有不合法字元。');
            }

            if (! in_array($key, ['fontFamily', 'textColor', 'gridColor', 'background', 'strokeColor', 'tooltipFill'], true)
                && ! is_numeric($value)) {
                throw new InvalidArgumentException("Chart style {$key} 必須是數字。");
            }
        }

        $this->style = array_merge($this->style, $style);

        return $this;
    }

    /** 圖表字型，同時用於 PDF 匯出（需內嵌字型才能輸出中日韓文字）。 */
    public function font(string $family, ?string $pdfFont = null): static
    {
        $this->style(['fontFamily' => $family]);

        if ($pdfFont !== null) {
            if (! in_array($pdfFont, ['notosans-tc', 'notosans-sc', 'notosans-jp', 'notosans-kr', 'cairo-arabic', 'opensans-cyrillic', 'rubik-hebrew', 'sarabun-thai'], true)) {
                throw new InvalidArgumentException("Chart PDF 字型未提供 [{$pdfFont}]。");
            }

            $this->export ??= ['formats' => ['png', 'pdf', 'csv'], 'filename' => $this->key() ?? 'chart'];
            $this->export['font'] = $pdfFont;
        }

        return $this;
    }

    /* 驅動 ------------------------------------------------------------- */

    /**
     * 選擇繪圖驅動（預設見 config cg-components.chart.driver）。
     * 規格裡不支援的能力會在前端安全降級；要在伺服器端就擋下請用 requireSupport()。
     */
    public function driver(string $name): static
    {
        $this->driver = $this->token($name, 'Chart driver');

        return $this;
    }

    public function driverName(): string
    {
        return $this->driver ?? app(ChartDriverManager::class)->default();
    }

    public function resolvedDriver(): ChartDriver
    {
        return app(ChartDriverManager::class)->get($this->driverName());
    }

    /**
     * 驅動專屬選項（遞迴合併）。通用規格以外的東西都放這裡，例如
     * driverOptions('chartjs', ['merge' => ['options' => […]]])。
     *
     * @param  array<string, mixed>  $options
     */
    public function driverOptions(string $driver, array $options): static
    {
        $this->driverOptions[$driver] = array_replace_recursive($this->driverOptions[$driver] ?? [], $options);

        return $this;
    }

    /**
     * 目前驅動的原生設定合併（amCharts：chart／xAxis／yAxis／yAxis2／cursor／legend／series.{key}；
     * Chart.js：直接深度合併進 config）。換驅動時這些設定不會跟著套用到別的驅動。
     *
     * @param  array<string, mixed>  $settings
     */
    public function native(array $settings): static
    {
        return $this->driverOptions($this->driverName(), ['merge' => $settings]);
    }

    /** 規格需要、但目前驅動沒有的能力（空陣列＝完整支援）。 */
    public function unsupported(): array
    {
        return ChartCapabilities::missing($this->spec(), $this->resolvedDriver()->capabilities(), $this->driverName());
    }

    /** 嚴格模式：驅動缺任何一項能力就丟例外，而不是讓前端靜默降級。 */
    public function requireSupport(): static
    {
        $missing = $this->unsupported();

        if ($missing !== []) {
            throw new InvalidArgumentException(
                "Chart driver [{$this->driverName()}] 不支援：".implode('、', $missing).'。'
            );
        }

        return $this;
    }

    /**
     * 對最終規格做最後修改（單一實例的擴充點）。Closure 收到規格陣列、回傳規格陣列。
     *
     * @param  Closure(array<string, mixed>): array<string, mixed>  $tap
     */
    public function tapSpec(Closure $tap): static
    {
        $this->specTaps[] = $tap;

        return $this;
    }

    /**
     * 註冊命名預設，之後 ->preset('dashboard') 一行套用整組設定。
     *
     * @param  Closure(static): mixed  $configure
     */
    public static function definePreset(string $name, Closure $configure): void
    {
        static::$presets[$name] = $configure;
    }

    public function preset(string $name): static
    {
        if (! isset(static::$presets[$name])) {
            throw new InvalidArgumentException("Chart preset [{$name}] 未定義（Chart::definePreset）。");
        }

        (static::$presets[$name])($this);

        return $this;
    }

    public static function flushPresets(): void
    {
        static::$presets = [];
    }

    /**
     * 【amCharts 專屬】直接使用 amCharts 5 JSON config（JsonParser 格式），免學習／免遷移。
     * 元件仍然負責資料載入、工具列、縮放同步、匯出與更新；
     * rows 會自動寫入 config 中 ref 名稱為 "data" 的資料。
     *
     * @param  array<string, mixed>  $config
     */
    public function rawConfig(array $config): static
    {
        if (! isset($config['type']) || ! is_string($config['type'])) {
            throw new InvalidArgumentException('rawConfig 最上層必須有 "type"（例如 XYChart）。');
        }

        $this->type = 'raw';
        $this->driver ??= 'amcharts';

        return $this->driverOptions('amcharts', ['raw' => $config]);
    }

    /**
     * 【amCharts 專屬】原生設定合併：key 為 chart／xAxis／yAxis／yAxis2／cursor／legend／series.{key}，
     * 值就是 amCharts .new(root, { … }) 的 settings。Color／Percent 用 {"type":"Color","value":"#f00"}。
     * 等同 driverOptions('amcharts', ['merge' => …])。
     *
     * @param  array<string, array<string, mixed>>  $settings
     */
    public function amchart(array $settings): static
    {
        return $this->driverOptions('amcharts', ['merge' => $settings]);
    }

    /**
     * 宣告前端註冊的擴充 hook 名稱（registerChartHook）。只能引用名稱，
     * 不接受任何伺服器傳來的程式碼。
     */
    public function hook(string $name): static
    {
        $this->hook = $this->token($name, 'Chart hook');

        return $this;
    }

    /* 甘特圖 ----------------------------------------------------------- */

    /**
     * @param  array<string, mixed>  $options  durationUnit, editable, weekends, excludeWeekends, holidays
     */
    public function ganttOptions(array $options): static
    {
        if (isset($options['durationUnit']) && ! in_array($options['durationUnit'], self::DURATION_UNITS, true)) {
            throw new InvalidArgumentException('Gantt durationUnit 不合法。');
        }

        $this->gantt = array_merge($this->gantt, $options);

        if (isset($this->gantt['holidays'])) {
            $this->gantt['holidays'] = array_map(fn (mixed $date): int => $this->timestamp($date), (array) $this->gantt['holidays']);
        }

        return $this;
    }

    /**
     * 每個任務：id、name、start、duration（工作日，0＝里程碑）、
     * progress（0–100）、parent、link（後續任務 id）、color。
     *
     * @param  list<array<string, mixed>>  $tasks
     */
    public function tasks(array $tasks): static
    {
        $this->type = 'gantt';
        $ids = [];

        foreach ($tasks as $task) {
            foreach (['id', 'name', 'start'] as $required) {
                if (! isset($task[$required])) {
                    throw new InvalidArgumentException("Gantt 任務缺少 [{$required}]。");
                }
            }

            if (in_array($task['id'], $ids, true)) {
                throw new InvalidArgumentException("Gantt 任務 id 重複 [{$task['id']}]。");
            }

            $ids[] = $task['id'];
        }

        foreach ($tasks as $task) {
            foreach ((array) ($task['link'] ?? []) as $to) {
                if (! in_array($to, $ids, true)) {
                    throw new InvalidArgumentException("Gantt 任務 [{$task['id']}] 連到不存在的 [{$to}]。");
                }
            }

            if (isset($task['parent']) && ! in_array($task['parent'], $ids, true)) {
                throw new InvalidArgumentException("Gantt 任務 [{$task['id']}] 的 parent 不存在。");
            }
        }

        $this->tasks = $tasks;

        return $this;
    }

    /* 輸出 ------------------------------------------------------------- */

    /** @return array<string, mixed> */
    public function spec(): array
    {
        $time = $this->time;

        $spec = [
            'type' => $this->type,
            'label' => $this->label,
            'categoryField' => $this->categoryField,
            'dateField' => $this->dateField,
            'series' => array_map(static fn (ChartSeries $series): array => $series->toArray(), $this->series),
            'axes' => $this->axes === [] ? null : ['y1' => $this->axes[1] ?? null, 'y2' => $this->axes[2] ?? null],
            'time' => $this->dateField === null ? null : $time,
            'cursor' => $this->cursor,
            'emptyCursor' => $this->emptyCursor,
            'zoom' => $this->zoom,
            'sync' => $this->sync,
            'syncCall' => $this->syncCall,
            'scrollbar' => ($this->scrollbar['x'] || $this->scrollbar['y']) ? $this->scrollbar : null,
            'legend' => $this->legend,
            'legendValues' => $this->legend && $this->legendValues ? true : null,
            'export' => $this->export,
            'refresh' => $this->refreshSeconds ?: null,
            'window' => $this->windowSize ?: null,
            'source' => $this->source,
            'sourceArgs' => $this->sourceArgs ?: null,
            'theme' => $this->theme,
            'palette' => $this->palette ?: null,
            'style' => $this->style ?: null,
            'hook' => $this->hook,
            'driver' => $this->driverName(),
            'driverOptions' => $this->driverOptionsForSpec(),
            'marks' => $this->marks ?: null,
            'numberFormat' => $this->numberFormat,
            'gantt' => $this->type === 'gantt' ? $this->ganttSpec() : null,
            'locale' => $this->chartLocale(),
        ];

        $spec = array_filter($spec, static fn (mixed $value): bool => $value !== null);

        foreach ($this->specTaps as $tap) {
            $spec = $tap($spec);
        }

        return $spec;
    }

    /** @return array<string, array<string, mixed>>|null */
    private function driverOptionsForSpec(): ?array
    {
        $options = $this->driverOptions;
        $name = $this->driverName();
        $defaults = $this->resolvedDriver()->defaults();

        if ($defaults !== []) {
            $options[$name] = array_replace_recursive($defaults, $options[$name] ?? []);
        }

        return $options === [] ? null : $options;
    }

    /** @return array<int, array<string, mixed>> */
    public function resolvedRows(): array
    {
        $rows = $this->evaluate($this->rows);

        if ($rows instanceof Arrayable) {
            $rows = $rows->toArray();
        }

        if (! is_array($rows)) {
            throw new InvalidArgumentException('Chart data 必須回傳陣列。');
        }

        return array_map(function (mixed $row): array {
            $row = is_array($row) ? $row : (array) $row;

            if ($this->dateField !== null && array_key_exists($this->dateField, $row)) {
                $row[$this->dateField] = $this->timestamp($row[$this->dateField]);
            }

            return $row;
        }, array_values($rows));
    }

    protected function viewData(): array
    {
        $this->assertConsistent();

        $spec = $this->spec();
        $attributes = [
            'data-chart' => json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'data-chart-source-args' => $this->sourceArgs === [] ? null
                : json_encode($this->sourceArgs, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ];

        $rows = $this->type === 'gantt' ? [] : $this->resolvedRows();
        $showsEmpty = ! in_array($this->type, ['gantt', 'raw'], true);

        return [
            'spec' => $spec,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'emptyText' => $this->emptyText ?? __('No data'),
            'emptyHint' => $this->emptyHint,
            'showsEmpty' => $showsEmpty,
            // 有 source 時先隱藏，等第一次載入完成再由前端決定
            'emptyHidden' => ! $showsEmpty || $this->source !== null || $this->rowsHaveData($rows),
            'domId' => 'cg-chart-'.Str::lower(substr(hash('xxh128', $this->key() ?? 'instance-'.spl_object_id($this)), 0, 12)),
            'height' => $this->height,
            'label' => $this->label,
            'rows' => $rows,
            'chartAttributes' => $attributes,
            'hasReadout' => in_array($this->cursor, ['segment', 'multi'], true),
            'ranges' => $this->time['ranges'] ?? [],
            'granularity' => $this->time['granularity'] ?? [],
            'exportFormats' => $this->export['formats'] ?? [],
            'canRefresh' => $this->source !== null,
            'styleVars' => $this->styleVariables(),
        ];
    }

    private function assertConsistent(): void
    {
        $problems = $this->resolvedDriver()->validate($this->spec());

        if ($problems !== []) {
            throw new InvalidArgumentException(implode(' ', $problems));
        }

        $pie = in_array($this->type, ['pie', 'donut'], true);

        if ($this->type === 'gantt') {
            if ($this->tasks === []) {
                throw new InvalidArgumentException('Gantt 至少需要一個任務（tasks()）。');
            }

            return;
        }

        if ($this->type === 'raw') {
            return;
        }

        if ($this->series === []) {
            throw new InvalidArgumentException('Chart 至少需要一條 ChartSeries。');
        }

        if ($pie && $this->categoryField === null) {
            throw new InvalidArgumentException('Pie／Donut 需要 categoryField()。');
        }

        if (! $pie && $this->categoryField === null && $this->dateField === null) {
            throw new InvalidArgumentException('XY 圖表需要 categoryField() 或 dateField()。');
        }

        if ($this->type === 'bar' && $this->dateField !== null) {
            throw new InvalidArgumentException('橫向 bar 不支援時間軸，請改用 column。');
        }

        if ($this->type === 'bar' && collect($this->series)->contains(fn (ChartSeries $series): bool => ($series->toArray()['axis'] ?? 1) === 2)) {
            throw new InvalidArgumentException('橫向 bar 不支援 Y2 軸。');
        }

        foreach ($this->marks as $mark) {
            if (in_array($mark['kind'], ['date', 'period'], true) && $this->dateField === null) {
                throw new InvalidArgumentException('markDate／markPeriod 需要先設定 dateField()。');
            }

            if (($mark['axis'] ?? 1) === 2 && ! collect($this->series)->contains(fn (ChartSeries $series): bool => ($series->toArray()['axis'] ?? 1) === 2)) {
                throw new InvalidArgumentException('mark 指定 Y2 軸，但沒有任何序列使用 Y2。');
            }

            if ($pie) {
                throw new InvalidArgumentException('Pie／Donut 不支援 mark。');
            }
        }

        if ($this->refreshSeconds > 0 && $this->source === null) {
            throw new InvalidArgumentException('Chart refresh() 需要 source()。');
        }

        if ($this->syncCall !== null && $this->source === null) {
            throw new InvalidArgumentException('Chart syncZoom() 的 Linker call 需要先掛載 linker／stateless 並設定 source()。');
        }

        if ($this->source !== null && $this->linkerConfiguration === null) {
            throw new InvalidArgumentException('Chart source() 需要先呼叫 linker() 或 stateless() 掛載 Linker。');
        }
    }

    /**
     * 與前端 hasData() 同一套規則：至少一列、且至少一個序列有數值。
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function rowsHaveData(array $rows): bool
    {
        if ($rows === []) {
            return false;
        }

        $keys = array_map(static fn (ChartSeries $series): string => $series->key(), $this->series);

        if ($keys === []) {
            return true;
        }

        foreach ($rows as $row) {
            foreach ($keys as $key) {
                $value = $row[$key] ?? null;

                if ($value !== null && $value !== '' && is_numeric($value)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    private function ganttSpec(): array
    {
        $categories = [];
        $items = [];

        foreach ($this->tasks as $task) {
            $categories[] = array_filter([
                'id' => (string) $task['id'],
                'name' => (string) $task['name'],
                'parentId' => isset($task['parent']) ? (string) $task['parent'] : null,
                'color' => isset($task['color']) ? self::assertColor($task['color'], 'Gantt color') : null,
            ], static fn (mixed $value): bool => $value !== null);

            $items[] = array_filter([
                'id' => (string) $task['id'],
                'start' => $this->timestamp($task['start']),
                'duration' => (float) ($task['duration'] ?? 1),
                'progress' => min(1, max(0, ((float) ($task['progress'] ?? 0)) / 100)),
                'linkTo' => isset($task['link']) ? array_map('strval', (array) $task['link']) : null,
            ], static fn (mixed $value): bool => $value !== null);
        }

        return ['options' => $this->gantt, 'categories' => $categories, 'items' => $items];
    }

    /** @return array<string, string> */
    private function styleVariables(): array
    {
        $vars = [];

        foreach (['background' => '--cg-chart-background', 'textColor' => '--cg-chart-text'] as $key => $variable) {
            if (isset($this->style[$key])) {
                $vars[$variable] = (string) $this->style[$key];
            }
        }

        return $vars;
    }

    private function chartLocale(): string
    {
        $locale = str_replace('-', '_', app()->getLocale());

        return match (true) {
            str_starts_with($locale, 'zh_TW'), str_starts_with($locale, 'zh_HK'), str_starts_with($locale, 'zh_Hant') => 'zh_Hant',
            str_starts_with($locale, 'zh') => 'zh_Hans',
            default => 'en',
        };
    }

    private function timestamp(mixed $value): int
    {
        if (is_int($value) || is_float($value)) {
            return (int) $value;
        }

        if ($value instanceof CarbonInterface) {
            return (int) $value->valueOf();
        }

        if ($value instanceof DateTimeInterface) {
            return (int) Carbon::instance($value)->valueOf();
        }

        if (is_string($value) && trim($value) !== '') {
            if (ctype_digit($value)) {
                return (int) $value;
            }

            try {
                return (int) Carbon::parse($value)->valueOf();
            } catch (\Throwable) {
                // 落到下面統一錯誤。
            }
        }

        throw new InvalidArgumentException('Chart 日期值無法解析。');
    }

    private function field(string $field): string
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $field)) {
            throw new InvalidArgumentException("Chart 資料欄位名稱不合法 [{$field}]。");
        }

        return $field;
    }

    private function token(string $value, string $what): string
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $value)) {
            throw new InvalidArgumentException("{$what} 不合法 [{$value}]。");
        }

        return $value;
    }

    public static function assertColor(string $color, string $what): string
    {
        if (! preg_match('/^(#[0-9a-fA-F]{3,8}|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\))$/', $color)) {
            throw new InvalidArgumentException("{$what} 必須是 #hex 或 rgb()/rgba() 色彩 [{$color}]。");
        }

        return $color;
    }
}
