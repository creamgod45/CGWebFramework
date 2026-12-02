<?php

namespace Cg\ComponentFramework\Component\Table\Filters;

use Cg\ComponentFramework\Component\Table\Filters\Dates\DateSegment;
use Cg\ComponentFramework\Component\Table\Filters\Dates\RelativePeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use DateTimeInterface;
use InvalidArgumentException;
use Throwable;

/**
 * 日期篩選器（以「天」為單位）；DateTimeFilter 是精確到分鐘或秒的版本。
 *
 * DateFilter::make('created_at', '建立日期')                       // 起～迄（預設）
 *     ->range('2026-11-12', '2026-12-12')                           // 只能選這段期間
 *     ->presets(['-7d' => '最近 7 天', '-1M' => '最近一個月'])      // 時間週期快速選項
 *     ->default('-7d')
 *
 * 可接受的值（default()、range() 與 query string 都通用）：
 * - Carbon／DateTimeInterface、CarbonPeriod
 * - 日期字串：2026-11-12、2026/11/12；區間字串：2026-11-12~2026-12-12
 * - 時間週期：-3d（過去 3 天～現在）、+5h（現在～未來 5 小時），語法見 RelativePeriod
 * - ['from' => …, 'to' => …]、['period' => '-7d']
 * - 多段時間：上述任一種組成的 list，例如 ['-7d', ['from' => '2026-01-01', 'to' => '2026-01-31']]
 *
 * 驗證：日期格式、起始不能晚於結束（validateOrder(false) 可關閉，改為自動對調）、
 * 必須落在 range() 之內、段數不能超過 multiple() 的上限。驗證失敗時不套用篩選，
 * 錯誤訊息顯示在控制項下方，輸入值原樣回填。
 */
class DateFilter extends BaseFilter
{
    private const MAX_INPUT_LENGTH = 100;

    private const GRAIN_RANK = ['second' => 0, 'minute' => 1, 'day' => 2];

    protected string $view = 'cg-component::Table.Filters.DateFilterView';

    protected bool $between = true;

    protected bool $validateOrder = true;

    protected int $maxSegments = 1;

    protected mixed $range = null;

    /** @var array<string, string> 週期語法 => 顯示文字 */
    protected array $presets = [];

    protected string $fromLabel = '起';

    protected string $toLabel = '迄';

    protected string $customLabel = '自訂日期';

    /** false＝只選單一日期（比對整天）；true＝起～迄區間。 */
    public function between(bool $condition = true): static
    {
        $this->between = $condition;

        return $this;
    }

    public function isBetween(): bool
    {
        return $this->between;
    }

    /** 起始不能晚於結束；關閉後改為自動對調兩端。 */
    public function validateOrder(bool $condition = true): static
    {
        $this->validateOrder = $condition;

        return $this;
    }

    /** 允許同時輸入多段時間（任一段符合即可），$max 為段數上限。 */
    public function multiple(int $max = 5): static
    {
        if ($max < 1 || $max > 20) {
            throw new InvalidArgumentException('DateFilter multiple() 的段數上限必須介於 1 到 20。');
        }

        $this->maxSegments = $max;

        return $this;
    }

    public function getMaxSegments(): int
    {
        return $this->maxSegments;
    }

    /**
     * 限制可選擇的時間範圍。
     *
     * range('2026-11-12', '2026-12-12')   兩端（任一端可為 null 表示不設限）
     * range('2026-11-12~2026-12-12')      區間字串
     * range('-30d')                       過去 30 天～現在，每次渲染依當下時間重算
     * range([['2026-11-01', '2026-11-10'], '-7d'])  多段：落在任一段內即可
     */
    public function range(mixed $from, mixed $to = null): static
    {
        $range = self::normalizeDeclaration(func_num_args() >= 2 ? ['from' => $from, 'to' => $to] : $from);

        $this->assertDeclaration($range, 'range');
        $this->range = $range;

        return $this;
    }

    /**
     * 尚未送出篩選時的預設值；可傳兩個參數表示起～迄。
     */
    public function default(mixed $value, mixed $to = null): static
    {
        $default = self::normalizeDeclaration(func_num_args() >= 2 ? ['from' => $value, 'to' => $to] : $value);

        $this->assertDeclaration($default, 'default');

        return parent::default($default);
    }

    /** @param  array<array-key, string>  $presets  週期語法 => 顯示文字，例如 ['-7d' => '最近 7 天']（PHP 會把純數字字串 key 轉成 int，所以要在執行期檢查） */
    public function presets(array $presets): static
    {
        foreach (array_keys($presets) as $period) {
            if (! is_string($period) || RelativePeriod::parse($period) === null) {
                throw new InvalidArgumentException("DateFilter preset 不是有效的時間週期 [{$period}]。");
            }
        }

        $this->presets = $presets;

        return $this;
    }

    public function fromLabel(string $label): static
    {
        $this->fromLabel = $label;

        return $this;
    }

    public function toLabel(string $label): static
    {
        $this->toLabel = $label;

        return $this;
    }

    public function validate(mixed $raw): array
    {
        return $this->evaluateInput($raw)['errors'];
    }

    /** @return list<DateSegment>|null */
    public function parse(mixed $raw): ?array
    {
        $result = $this->evaluateInput($raw);

        return $result['errors'] === [] && $result['segments'] !== [] ? $result['segments'] : null;
    }

    /** @return list<DateSegment> 目前生效的可選範圍（相對週期會依當下時間計算） */
    public function windows(): array
    {
        if ($this->range === null) {
            return [];
        }

        $result = $this->evaluateInput($this->range, limit: false, order: true, max: PHP_INT_MAX);

        // 設定錯誤（例如兩端顛倒）不能默默變成「不限制」。
        if ($result['errors'] !== []) {
            throw new InvalidArgumentException(static::class." range() 不合法 [{$this->name()}]：".implode(' ', $result['errors']));
        }

        return $result['segments'];
    }

    // ---- 子類別（DateTimeFilter）覆寫的精度設定 ----

    /** 比對與顯示的最小單位：day、minute 或 second。 */
    protected function grain(): string
    {
        return 'day';
    }

    protected function inputType(): string
    {
        return 'date';
    }

    protected function inputFormat(): string
    {
        return 'Y-m-d';
    }

    protected function noun(): string
    {
        return '日期';
    }

    /** 送進資料庫比對的字串：日期篩選只比對日期部分，日期與日期時間欄位都適用。 */
    protected function queryValue(CarbonImmutable $moment): string
    {
        return $moment->toDateString();
    }

    // ---- 套用 ----

    protected function applyToQuery(mixed $query, string $column, mixed $value): void
    {
        $query->where(function (mixed $group) use ($column, $value): void {
            foreach ($value as $segment) {
                $group->orWhere(function (mixed $inner) use ($column, $segment): void {
                    if ($segment->from !== null) {
                        $inner->where($column, '>=', $this->queryValue($segment->from));
                    }

                    if ($segment->until !== null) {
                        $inner->where($column, '<', $this->queryValue($segment->until));
                    }
                });
            }
        });
    }

    protected function matches(mixed $state, mixed $value): bool
    {
        $moment = $this->momentFromState($state);

        if ($moment === null) {
            return false;
        }

        foreach ($value as $segment) {
            if ($segment->contains($moment)) {
                return true;
            }
        }

        return false;
    }

    protected function defaultIndicator(mixed $value): string
    {
        return $this->label.'：'.implode('、', array_map(static fn (DateSegment $segment): string => $segment->label, $value));
    }

    protected function controlDataFor(mixed $value, mixed $raw, string $inputName, string $inputId): array
    {
        $rows = $this->rowsFrom($raw) ?? [];
        $multiple = $this->maxSegments > 1;

        if ($rows === [] || ($multiple && count($rows) < $this->maxSegments)) {
            $rows[] = ['period' => null, 'from' => null, 'to' => null];
        }

        $periodOptions = $this->presets;

        foreach ($rows as $row) {
            if ($row['period'] !== null && ! array_key_exists($row['period'], $periodOptions)) {
                $period = RelativePeriod::parse($row['period']);
                $periodOptions[$row['period']] = $period?->describe() ?? $row['period'];
            }
        }

        $windows = $this->windows();
        [$min, $max] = $this->inputLimits($windows);
        $disabledPeriods = $this->periodsOutsideWindows($windows);
        $controls = [];

        foreach ($rows as $index => $row) {
            $from = $this->inputValue($row['from']);
            $to = $this->inputValue($row['to']);
            $showTo = $this->between || ($to !== '' && $to !== $from);
            $structured = $multiple || $showTo || $periodOptions !== [];
            $base = $multiple ? $inputName.'['.$index.']' : $inputName;

            $controls[] = [
                'periodName' => $base.'[period]',
                'fromName' => $structured ? $base.'[from]' : $inputName,
                'toName' => $base.'[to]',
                'idPrefix' => $inputId.'-'.$index,
                'period' => $row['period'] ?? '',
                'from' => $from,
                'to' => $to,
                'showTo' => $showTo,
            ];
        }

        return [
            'value' => $value,
            'rows' => $controls,
            'periodOptions' => $periodOptions,
            'disabledPeriods' => $disabledPeriods,
            'outOfRangeLabel' => '（超出可選範圍）',
            'customLabel' => $this->customLabel,
            'fromLabel' => $this->fromLabel,
            'toLabel' => $this->toLabel,
            'inputType' => $this->inputType(),
            'step' => $this->grain() === 'second' ? 1 : null,
            'min' => $min,
            'max' => $max,
            'rangeHint' => $windows === [] ? null : '可選範圍：'.$this->describeWindows($windows),
        ];
    }

    // ---- 解析 ----

    /**
     * @return array{segments: list<DateSegment>, errors: list<string>}
     */
    private function evaluateInput(mixed $raw, bool $limit = true, bool $order = true, ?int $max = null): array
    {
        $rows = $this->rowsFrom($raw);

        if ($rows === null) {
            return ['segments' => [], 'errors' => ['篩選值的格式不正確。']];
        }

        $max ??= $this->maxSegments;

        if (count($rows) > $max) {
            return ['segments' => [], 'errors' => [$max === 1 ? '只能輸入一段時間。' : "最多只能輸入 {$max} 段時間。"]];
        }

        $now = CarbonImmutable::now($this->timezone());
        $segments = [];
        $errors = [];

        foreach ($rows as $row) {
            $segment = $this->segmentFromRow($row, $now, $order);

            if (is_string($segment)) {
                $errors[] = $segment;
            } elseif ($segment !== null) {
                $segments[] = $segment;
            }
        }

        if ($errors === [] && $limit && $this->range !== null) {
            $windows = $this->windows();

            foreach ($segments as $index => $segment) {
                $limited = $this->limit($segment, $windows);

                if ($limited === null) {
                    $errors[] = '只能選擇 '.$this->describeWindows($windows).' 之間的'.$this->noun().'。';

                    break;
                }

                $segments[$index] = $limited;
            }
        }

        return $errors === []
            ? ['segments' => $segments, 'errors' => []]
            : ['segments' => [], 'errors' => array_values(array_unique($errors))];
    }

    /**
     * 把各種輸入形式攤平成「列」；結構本身不合法時回傳 null。
     *
     * @return list<array{period: string|null, from: mixed, to: mixed}>|null
     */
    private function rowsFrom(mixed $raw): ?array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        if (is_array($raw) && array_is_list($raw)) {
            $rows = [];

            foreach ($raw as $item) {
                if (is_array($item) && array_is_list($item)) {
                    return null;
                }

                $row = $this->singleRow($item);

                if ($row === false) {
                    return null;
                }

                if ($row !== null) {
                    $rows[] = $row;
                }
            }

            return $rows;
        }

        $row = $this->singleRow($raw);

        return $row === false ? null : ($row === null ? [] : [$row]);
    }

    /** @return array{period: string|null, from: mixed, to: mixed}|false|null  false＝格式不合法；null＝空白 */
    private function singleRow(mixed $item): array|false|null
    {
        if ($item instanceof CarbonPeriod) {
            return ['period' => null, 'from' => $item->getStartDate(), 'to' => $item->getEndDate()];
        }

        if ($item instanceof DateTimeInterface) {
            return ['period' => null, 'from' => $item, 'to' => $item];
        }

        if (is_string($item)) {
            $text = trim(RelativePeriod::halfWidth($item));

            if ($text === '') {
                return null;
            }

            if (RelativePeriod::isPeriod($text)) {
                return ['period' => $text, 'from' => null, 'to' => null];
            }

            if (str_contains($text, '~')) {
                [$from, $to] = array_map('trim', explode('~', $text, 2));

                return ['period' => null, 'from' => $from === '' ? null : $from, 'to' => $to === '' ? null : $to];
            }

            return ['period' => null, 'from' => $text, 'to' => $text];
        }

        if (! is_array($item) || array_diff(array_keys($item), ['period', 'from', 'to']) !== []) {
            return false;
        }

        $period = $item['period'] ?? null;
        $from = $item['from'] ?? null;
        $to = $item['to'] ?? null;

        foreach ([$from, $to] as $bound) {
            if ($bound !== null && ! is_string($bound) && ! $bound instanceof DateTimeInterface) {
                return false;
            }
        }

        if ($period !== null && ! is_string($period)) {
            return false;
        }

        $period = $period === null ? null : trim(RelativePeriod::halfWidth($period));
        $from = $from === '' ? null : $from;
        $to = $to === '' ? null : $to;

        if ($period !== null && $period !== '') {
            return ['period' => $period, 'from' => null, 'to' => null];
        }

        return $from === null && $to === null ? null : ['period' => null, 'from' => $from, 'to' => $to];
    }

    /** @param  array{period: string|null, from: mixed, to: mixed}  $row */
    private function segmentFromRow(array $row, CarbonImmutable $now, bool $enforceOrder): DateSegment|string|null
    {
        $grain = $this->grain();

        if ($row['period'] !== null) {
            $period = RelativePeriod::parse($row['period']);

            if ($period === null) {
                return '無法辨識的時間週期「'.$this->clip($row['period']).'」。';
            }

            [$start, $end] = $period->bounds($now);

            return new DateSegment(
                $this->floor($start, $grain),
                $this->step($this->floor($end, $grain), $grain),
                $this->presets[$row['period']] ?? $this->presets[$period->source] ?? $period->describe(),
            );
        }

        $from = $row['from'] === null ? null : $this->bound($row['from']);
        $to = $row['to'] === null ? null : $this->bound($row['to']);

        foreach ([$from, $to] as $bound) {
            if (is_string($bound)) {
                return $bound;
            }
        }

        if ($from === null && $to === null) {
            return null;
        }

        if ($from !== null && $to !== null && $from[0]->greaterThan($to[0])) {
            if ($enforceOrder && $this->validateOrder) {
                return '起始'.$this->noun().'不能晚於結束'.$this->noun().'。';
            }

            [$from, $to] = [$to, $from];
        }

        $fromText = $from === null ? null : $this->display($from[0], $from[1]);
        $toText = $to === null ? null : $this->display($to[0], $to[1]);

        $label = match (true) {
            $fromText !== null && $toText !== null => $fromText === $toText ? $fromText : $fromText.' ～ '.$toText,
            $fromText !== null => $fromText.' 起',
            default => '至 '.$toText,
        };

        return new DateSegment($from[0] ?? null, $to === null ? null : $this->step($to[0], $to[1]), $label);
    }

    /**
     * 解析單一時間點；字串只接受 Y-m-d [H:i[:s]]（可用 / 或 . 分隔、可帶 T），
     * 不用 Carbon::parse，避免 "next monday" 這類自然語言與溢位日期（2026-02-31）被默默接受。
     *
     * @return array{CarbonImmutable, string}|string [時間點（已對齊精度）, 精度]，或錯誤訊息
     */
    private function bound(mixed $value): array|string
    {
        $grain = $this->grain();

        if ($value instanceof DateTimeInterface) {
            return [$this->floor(CarbonImmutable::instance($value)->setTimezone($this->timezone()), $grain), $grain];
        }

        if (! is_string($value)) {
            return $this->noun().'格式不正確。';
        }

        $text = trim(RelativePeriod::halfWidth($value));
        $invalid = '「'.$this->clip($text).'」不是有效的'.$this->noun().'。';

        if (strlen($text) > self::MAX_INPUT_LENGTH) {
            return $invalid;
        }

        $normalized = preg_replace('/(?<=\d)T(?=\d)/', ' ', str_replace(['/', '.'], '-', $text)) ?? $text;

        if (! preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $normalized, $m)) {
            return $invalid;
        }

        [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        $hour = isset($m[4]) ? (int) $m[4] : 0;
        $minute = isset($m[5]) ? (int) $m[5] : 0;
        $second = isset($m[6]) ? (int) $m[6] : 0;

        if (! checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
            return $invalid;
        }

        $precision = isset($m[6]) ? 'second' : (isset($m[4]) ? 'minute' : 'day');
        $effective = self::GRAIN_RANK[$precision] >= self::GRAIN_RANK[$grain] ? $precision : $grain;

        try {
            $moment = CarbonImmutable::create($year, $month, $day, $hour, $minute, $second, $this->timezone());
        } catch (Throwable) {
            return $invalid;
        }

        return $moment === null ? $invalid : [$this->floor($moment, $effective), $effective];
    }

    /**
     * 目前時間下會超出 range() 的週期快速選項。相對週期的範圍每天都在變，
     * 例如 range 固定在上個月時，「最近 7 天」永遠選不了，選單裡要停用而不是讓使用者撞錯誤。
     *
     * @param  list<DateSegment>  $windows
     * @return list<string>
     */
    private function periodsOutsideWindows(array $windows): array
    {
        if ($windows === []) {
            return [];
        }

        $now = CarbonImmutable::now($this->timezone());
        $disabled = [];

        foreach (array_keys($this->presets) as $period) {
            $segment = $this->segmentFromRow(['period' => (string) $period, 'from' => null, 'to' => null], $now, true);

            if (! $segment instanceof DateSegment || $this->limit($segment, $windows) === null) {
                $disabled[] = (string) $period;
            }
        }

        return $disabled;
    }

    /** 把開放端點收進可選範圍；不在任何一段範圍內時回傳 null。 */
    private function limit(DateSegment $segment, array $windows): ?DateSegment
    {
        foreach ($windows as $window) {
            if ($segment->from === null && $segment->until !== null) {
                $inside = ($window->from === null || $segment->until->greaterThan($window->from))
                    && ($window->until === null || $segment->until->lessThanOrEqualTo($window->until));

                if ($inside) {
                    return $segment->withBounds($window->from, $segment->until);
                }

                continue;
            }

            if ($segment->until === null && $segment->from !== null) {
                if ($window->contains($segment->from)) {
                    return $segment->withBounds($segment->from, $window->until);
                }

                continue;
            }

            if ($window->covers($segment)) {
                return $segment;
            }
        }

        return null;
    }

    /** @param  list<DateSegment>  $windows */
    private function describeWindows(array $windows): string
    {
        return implode('、', array_map(function (DateSegment $window): string {
            $from = $window->from === null ? null : $this->display($window->from, $this->grain());
            $to = $window->until === null ? null : $this->display($this->last($window->until), $this->grain());

            return match (true) {
                $from !== null && $to !== null => $from.' ～ '.$to,
                $from !== null => $from.' 之後',
                default => $to.' 之前',
            };
        }, $windows));
    }

    /**
     * input 的 min／max 取所有可選範圍的外框；中間的空檔交給伺服器驗證。
     *
     * @param  list<DateSegment>  $windows
     * @return array{string|null, string|null}
     */
    private function inputLimits(array $windows): array
    {
        if ($windows === []) {
            return [null, null];
        }

        $froms = array_map(static fn (DateSegment $window): ?CarbonImmutable => $window->from, $windows);
        $untils = array_map(static fn (DateSegment $window): ?CarbonImmutable => $window->until, $windows);

        $min = in_array(null, $froms, true) ? null : min($froms);
        $max = in_array(null, $untils, true) ? null : max($untils);

        return [
            $min?->format($this->inputFormat()),
            $max === null ? null : $this->last($max)->format($this->inputFormat()),
        ];
    }

    private function inputValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $bound = $this->bound($value);

        if (is_string($bound)) {
            return is_string($value) ? $this->clip($value) : '';
        }

        return $bound[0]->format($this->inputFormat());
    }

    private function momentFromState(mixed $state): ?CarbonImmutable
    {
        if ($state === null || $state === '') {
            return null;
        }

        try {
            $moment = $state instanceof DateTimeInterface
                ? CarbonImmutable::instance($state)->setTimezone($this->timezone())
                : CarbonImmutable::parse((string) $state, $this->timezone());
        } catch (Throwable) {
            return null;
        }

        return $this->floor($moment, $this->grain());
    }

    private function floor(CarbonImmutable $moment, string $grain): CarbonImmutable
    {
        return match ($grain) {
            'day' => $moment->startOfDay(),
            'minute' => $moment->startOfMinute(),
            default => $moment->startOfSecond(),
        };
    }

    /** 往後推一個單位：把「含」的結束點轉成「不含」的 until。 */
    private function step(CarbonImmutable $moment, string $grain): CarbonImmutable
    {
        return $moment->add($grain, 1);
    }

    /** until（不含）的前一個單位，也就是使用者看到的最後一個可選值。 */
    private function last(CarbonImmutable $until): CarbonImmutable
    {
        return $until->sub($this->grain(), 1);
    }

    private function display(CarbonImmutable $moment, string $grain): string
    {
        return $moment->format(match ($grain) {
            'day' => 'Y-m-d',
            'minute' => 'Y-m-d H:i',
            default => 'Y-m-d H:i:s',
        });
    }

    private function timezone(): string
    {
        $timezone = config('app.timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'UTC';
    }

    private function clip(string $text): string
    {
        return mb_strlen($text) > 40 ? mb_substr($text, 0, 40).'…' : $text;
    }

    /** 宣告用的 list 裡，兩個元素的 list 視為 [起, 迄]：range([['2026-11-01', '2026-11-10'], …])。 */
    private static function normalizeDeclaration(mixed $value): mixed
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return $value;
        }

        return array_map(
            static fn (mixed $item): mixed => is_array($item) && array_is_list($item) && count($item) === 2 ? ['from' => $item[0], 'to' => $item[1]] : $item,
            $value,
        );
    }

    /** 宣告時只檢查格式；順序、可選範圍與段數要等到所有設定都完成後才檢查。 */
    private function assertDeclaration(mixed $value, string $method): void
    {
        $errors = $this->evaluateInput($value, limit: false, order: false, max: PHP_INT_MAX)['errors'];

        if ($errors !== []) {
            throw new InvalidArgumentException(static::class." {$method}() 的值不合法 [{$this->name()}]：".implode(' ', $errors));
        }
    }
}
