<?php

namespace Cg\ComponentFramework\Component\Table\Grouping;

use BackedEnum;
use Closure;
use InvalidArgumentException;
use Stringable;
use UnitEnum;

/**
 * 依欄位分組：同組紀錄排在一起，前面一列群組標題（含筆數），後面一列群組小計。
 *
 * Group::make('status', '狀態')
 * Group::make('customer.name', '客戶')->collapsible()       // Eloquent 關聯也可以
 * Group::make('created_at', '日期')->keyUsing(fn ($r) => $r->created_at->toDateString())
 *
 * 資料會先依群組欄位排序，再套用使用者選的排序，所以分頁也不會把同一組拆散到前後頁之外的順序。
 */
class Group
{
    protected string $label;

    protected ?Closure $keyResolver = null;

    protected ?Closure $titleResolver = null;

    protected ?string $orderDirection = 'asc';

    protected bool $collapsible = false;

    protected bool $collapsed = false;

    protected bool $summaries = true;

    final public function __construct(protected string $attribute, ?string $label = null)
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $attribute)) {
            throw new InvalidArgumentException("Group attribute 不合法 [{$attribute}]。");
        }

        $this->label = $label ?? $attribute;
    }

    public static function make(string $attribute, ?string $label = null): static
    {
        return new static($attribute, $label);
    }

    public function getName(): string
    {
        return $this->attribute;
    }

    public function getAttribute(): string
    {
        return $this->attribute;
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

    /** @param  Closure(mixed $record): mixed  $resolver  自訂分組依據（例如日期取到日） */
    public function keyUsing(?Closure $resolver): static
    {
        $this->keyResolver = $resolver;

        return $this;
    }

    /** @param  Closure(mixed $key, mixed $record): string  $resolver */
    public function titleUsing(?Closure $resolver): static
    {
        $this->titleResolver = $resolver;

        return $this;
    }

    /** null＝不額外排序（資料已經依群組排好時使用）。 */
    public function orderDirection(?string $direction): static
    {
        if ($direction !== null && ! in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException('Group orderDirection 只接受 asc、desc 或 null。');
        }

        $this->orderDirection = $direction;

        return $this;
    }

    public function getOrderDirection(): ?string
    {
        return $this->orderDirection;
    }

    public function collapsible(bool $condition = true, bool $collapsed = false): static
    {
        $this->collapsible = $condition;
        $this->collapsed = $condition && $collapsed;

        return $this;
    }

    public function isCollapsible(): bool
    {
        return $this->collapsible;
    }

    public function isCollapsed(): bool
    {
        return $this->collapsed;
    }

    /** 是否在每組最後輸出欄位彙總（只計算該組在本頁的紀錄）。 */
    public function summaries(bool $condition = true): static
    {
        $this->summaries = $condition;

        return $this;
    }

    public function hasSummaries(): bool
    {
        return $this->summaries;
    }

    public function getKey(mixed $record): string
    {
        $key = $this->keyResolver !== null ? ($this->keyResolver)($record) : data_get($record, $this->attribute);

        return match (true) {
            $key === null => '',
            $key instanceof BackedEnum => (string) $key->value,
            $key instanceof UnitEnum => $key->name,
            $key instanceof \DateTimeInterface => $key->format('Y-m-d H:i:s'),
            is_bool($key) => $key ? '1' : '0',
            is_scalar($key), $key instanceof Stringable => (string) $key,
            default => throw new InvalidArgumentException("Group [{$this->attribute}] 的分組值必須是 scalar。"),
        };
    }

    public function getTitle(string $key, mixed $record): string
    {
        if ($this->titleResolver !== null) {
            return (string) ($this->titleResolver)($key, $record);
        }

        $value = $this->keyResolver === null ? data_get($record, $this->attribute) : $key;

        if ($value instanceof UnitEnum && method_exists($value, 'label')) {
            return (string) $value->label();
        }

        return $key === '' ? '（未分組）' : $key;
    }
}
