<?php

namespace Cg\ComponentFramework\Component\Table\Filters;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Table\Source\QuerySource;
use Cg\ComponentFramework\Component\Table\Source\TableSource;
use Closure;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * 篩選器基底。
 *
 * 值的生命週期：query string 原始值 → validate()（有錯誤就不套用，並在控制項下方顯示）
 * → parse()（白名單、型別正規化，null＝未啟用）→ apply() 套到資料源
 * → indicators() 顯示在「目前篩選」。
 *
 * 預設以 field() 對欄位比對，同一份定義同時適用查詢與記憶體資料源；
 * Eloquent 的點號 field（customer.tier）會自動走 whereHas。
 * 需要客製時：query() 給查詢資料源，filterRecordsUsing() 給記憶體資料源。
 */
abstract class BaseFilter extends Component
{
    protected string $label;

    protected ?string $field = null;

    protected mixed $default = null;

    /** @var (Closure(mixed, mixed, static): mixed)|null */
    protected ?Closure $queryCallback = null;

    /** @var (Closure(mixed, mixed, static): bool)|null */
    protected ?Closure $recordCallback = null;

    /** @var string|(Closure(mixed, static): (string|list<string>|null))|null */
    protected string|Closure|null $indicator = null;

    final protected function __construct(string $name, ?string $label = null)
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException("Filter name 不合法 [{$name}]，只接受英數與底線。");
        }

        $this->nodeKey = $name;
        $this->label = $label ?? $name;
    }

    public static function make(string $name, ?string $label = null): static
    {
        return new static($name, $label);
    }

    public function name(): string
    {
        return (string) $this->nodeKey;
    }

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    /** 比對的欄位，預設與 name 相同；支援 Eloquent 關聯點號路徑。 */
    public function field(string $field): static
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $field)) {
            throw new InvalidArgumentException("Filter field 不合法 [{$field}]。");
        }

        $this->field = $field;

        return $this;
    }

    public function getField(): string
    {
        return $this->field ?? $this->name();
    }

    /** 尚未送出任何篩選時的預設值（使用 query string 的原始形式）。 */
    public function default(mixed $value): static
    {
        $this->default = $value;

        return $this;
    }

    public function getDefault(): mixed
    {
        return $this->default;
    }

    /** @param  (Closure(mixed $query, mixed $value, static $filter): mixed)|null  $callback */
    public function query(?Closure $callback): static
    {
        $this->queryCallback = $callback;

        return $this;
    }

    /** @param  (Closure(mixed $record, mixed $value, static $filter): bool)|null  $callback */
    public function filterRecordsUsing(?Closure $callback): static
    {
        $this->recordCallback = $callback;

        return $this;
    }

    /** @param  string|(Closure(mixed $value, static $filter): (string|list<string>|null))|null  $indicator */
    public function indicator(string|Closure|null $indicator): static
    {
        $this->indicator = $indicator;

        return $this;
    }

    /**
     * 檢查 query string 原始值；回傳錯誤訊息，空陣列代表沒有問題。
     * 有錯誤時 Table 不會套用這個篩選，並把訊息與原始輸入交回控制項顯示。
     *
     * @return list<string>
     */
    public function validate(mixed $raw): array
    {
        return [];
    }

    /** 把 query string 原始值正規化成啟用值；null 代表未啟用。 */
    abstract public function parse(mixed $raw): mixed;

    public function apply(TableSource $source, mixed $value): void
    {
        // 只寫了其中一種 callback、又沒有明確 field() 時，另一種資料源視為不支援，
        // 交給資料源丟出清楚錯誤，而不是默默用 name 當欄位去比對。
        $usesAttribute = $this->field !== null
            || ($this->queryCallback === null && $this->recordCallback === null);

        $query = match (true) {
            $this->queryCallback !== null => fn (mixed $query) => ($this->queryCallback)($query, $value, $this),
            $usesAttribute => fn (mixed $query) => QuerySource::constrain(
                $query,
                $this->getField(),
                fn (mixed $inner, string $column) => $this->applyToQuery($inner, $column, $value),
            ),
            default => null,
        };

        $record = match (true) {
            $this->recordCallback !== null => fn (mixed $record): bool => (bool) ($this->recordCallback)($record, $value, $this),
            $usesAttribute => fn (mixed $record): bool => $this->matches(
                static::normalizeState(data_get($record, $this->getField())),
                $value,
            ),
            default => null,
        };

        $source->filter($query, $record, $this->label);
    }

    /** @return list<string> */
    public function indicators(mixed $value): array
    {
        $indicator = $this->indicator instanceof Closure
            ? ($this->indicator)($value, $this)
            : ($this->indicator ?? $this->defaultIndicator($value));

        return array_values(array_filter(
            is_array($indicator) ? $indicator : [$indicator],
            static fn (mixed $item): bool => is_string($item) && $item !== '',
        ));
    }

    /**
     * 由 Table 呼叫：以表格指定的 input name 與目前值渲染控制項。
     *
     * @param  mixed  $raw  使用者送出的原始值（或預設值），驗證失敗時用來回填輸入框
     * @param  list<string>  $errors  validate() 的結果
     */
    public function renderControl(string $inputName, string $inputId, mixed $value, mixed $raw = null, array $errors = []): HtmlString
    {
        if (! $this->isVisible()) {
            return new HtmlString('');
        }

        return new HtmlString(view($this->getView(), array_merge(
            ['node' => $this, 'component' => $this],
            $this->controlDataFor($value, $raw, $inputName, $inputId),
            [
                'name' => $this->name(),
                'label' => $this->label,
                'inputName' => $inputName,
                'inputId' => $inputId,
                'errors' => $errors,
                'errorId' => $inputId.'-error',
            ],
            $this->additionalViewData,
        ))->render());
    }

    abstract protected function applyToQuery(mixed $query, string $column, mixed $value): void;

    abstract protected function matches(mixed $state, mixed $value): bool;

    abstract protected function defaultIndicator(mixed $value): string|array|null;

    /** @return array<string, mixed> */
    protected function controlData(mixed $value): array
    {
        return ['value' => $value];
    }

    /**
     * 需要原始輸入或 input name 才能組出控制項的篩選器（例如日期區間）覆寫這個方法。
     *
     * @return array<string, mixed>
     */
    protected function controlDataFor(mixed $value, mixed $raw, string $inputName, string $inputId): array
    {
        return $this->controlData($value);
    }

    protected function viewData(): array
    {
        // 篩選器只能在 Table 內透過 renderControl() 渲染，才拿得到正確的 input name。
        throw new InvalidArgumentException(static::class.' 只能放在 Table::filters() 內渲染。');
    }

    protected static function normalizeState(mixed $state): mixed
    {
        return $state instanceof \BackedEnum ? $state->value : $state;
    }
}
