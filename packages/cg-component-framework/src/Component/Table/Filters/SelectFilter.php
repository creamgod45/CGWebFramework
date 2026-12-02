<?php

namespace Cg\ComponentFramework\Component\Table\Filters;

use BackedEnum;
use Closure;
use InvalidArgumentException;
use UnitEnum;

/**
 * 下拉篩選器。送進來的值必須是 options 的 key，其他值一律視為未啟用，
 * 所以使用者無法藉由竄改 query string 帶入任意比對值。
 *
 * SelectFilter::make('status', '狀態')->options(['paid' => '已付款', 'pending' => '待付款'])
 * SelectFilter::make('status')->options(OrderStatus::class)->multiple()
 * SelectFilter::make('tier', '客戶等級')->field('customer.tier')->options([...])
 */
class SelectFilter extends BaseFilter
{
    protected string $view = 'cg-component::Table.Filters.SelectFilterView';

    /** @var array<int|string, string>|class-string<UnitEnum>|Closure */
    protected array|string|Closure $options = [];

    protected bool $multiple = false;

    protected string $placeholder = '全部';

    /** @param  array<int|string, string>|class-string<UnitEnum>|Closure  $options */
    public function options(array|string|Closure $options): static
    {
        if (is_string($options) && ! enum_exists($options)) {
            throw new InvalidArgumentException("SelectFilter options 字串必須是 enum class [{$options}]。");
        }

        $this->options = $options;

        return $this;
    }

    public function multiple(bool $condition = true): static
    {
        $this->multiple = $condition;

        return $this;
    }

    public function placeholder(string $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    /** @return array<string, string> value（字串化）→ label */
    public function getOptions(): array
    {
        $options = $this->evaluate($this->options);

        if (is_string($options)) {
            $options = $this->enumOptions($options);
        }

        if (! is_array($options)) {
            throw new InvalidArgumentException("SelectFilter [{$this->name()}] options 必須是 array。");
        }

        $normalized = [];

        foreach ($options as $value => $label) {
            $normalized[(string) $value] = (string) $label;
        }

        return $normalized;
    }

    public function parse(mixed $raw): mixed
    {
        $options = $this->getOptions();
        $values = array_values(array_unique(array_filter(
            array_map(
                static fn (mixed $value): ?string => is_string($value) || is_int($value) ? (string) $value : null,
                is_array($raw) ? $raw : [$raw],
            ),
            static fn (?string $value): bool => $value !== null && array_key_exists($value, $options),
        )));

        if ($values === []) {
            return null;
        }

        return $this->multiple ? $values : $values[0];
    }

    protected function applyToQuery(mixed $query, string $column, mixed $value): void
    {
        is_array($value) ? $query->whereIn($column, $value) : $query->where($column, $value);
    }

    protected function matches(mixed $state, mixed $value): bool
    {
        if ($state === null || ! is_scalar($state)) {
            return false;
        }

        $state = is_bool($state) ? ($state ? '1' : '0') : (string) $state;

        return in_array($state, is_array($value) ? $value : [$value], true);
    }

    protected function defaultIndicator(mixed $value): string
    {
        $options = $this->getOptions();
        $labels = array_map(
            static fn (string $item): string => $options[$item] ?? $item,
            is_array($value) ? $value : [$value],
        );

        return $this->label.'：'.implode('、', $labels);
    }

    protected function controlData(mixed $value): array
    {
        return [
            'value' => $value,
            'selected' => $value === null ? [] : (is_array($value) ? $value : [$value]),
            'options' => $this->getOptions(),
            'multiple' => $this->multiple,
            'placeholder' => $this->placeholder,
        ];
    }

    /**
     * @param  class-string<UnitEnum>  $enum
     * @return array<int|string, string>
     */
    private function enumOptions(string $enum): array
    {
        $options = [];

        foreach ($enum::cases() as $case) {
            $value = $case instanceof BackedEnum ? $case->value : $case->name;
            $options[$value] = method_exists($case, 'label') ? (string) $case->label() : $case->name;
        }

        return $options;
    }
}
