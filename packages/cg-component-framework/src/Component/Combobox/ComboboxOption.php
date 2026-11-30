<?php

namespace Cg\ComponentFramework\Component\Combobox;

use Cg\ComponentFramework\Component\Component;
use Closure;
use InvalidArgumentException;

class ComboboxOption extends Component
{
    protected string $view = 'cg-component::Combobox.ComboboxOptionView';

    protected string $value;

    protected string|Closure $label;

    protected string|Closure|null $description = null;

    /** @var array<int, string> */
    protected array $keywords = [];

    protected bool|Closure $disabled = false;

    final protected function __construct(string $value, string|Closure $label)
    {
        if ($value === '' || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new InvalidArgumentException('ComboboxOption value 不可為空或包含控制字元。');
        }

        $this->value = $value;
        $this->label = $label;
        $this->nodeKey = 'option-'.substr(hash('xxh128', $value), 0, 12);
    }

    public static function make(string|int|float $value, string|Closure $label): static
    {
        return new static((string) $value, $label);
    }

    public function description(string|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function keywords(string|array $keywords): static
    {
        $keywords = is_string($keywords) ? preg_split('/\s+/', trim($keywords)) : $keywords;

        foreach ($keywords ?: [] as $keyword) {
            if (! is_string($keyword)) {
                throw new InvalidArgumentException('ComboboxOption keywords 必須是字串或字串陣列。');
            }
        }

        $this->keywords = array_values(array_unique(array_filter(
            $keywords ?: [],
            static fn (string $keyword): bool => $keyword !== '',
        )));

        return $this;
    }

    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabled = $condition;

        return $this;
    }

    /** @return array{value: string, label: string, description: ?string, keywords: array<int, string>, disabled: bool} */
    public function resolve(): array
    {
        $label = $this->evaluate($this->label);
        $description = $this->evaluate($this->description);

        if (! is_string($label) || trim($label) === '') {
            throw new InvalidArgumentException("ComboboxOption [{$this->value}] label 必須是非空字串。");
        }

        if ($description !== null && ! is_string($description)) {
            throw new InvalidArgumentException("ComboboxOption [{$this->value}] description 必須是字串或 null。");
        }

        return [
            'value' => $this->value,
            'label' => $label,
            'description' => $description,
            'keywords' => $this->keywords,
            'disabled' => (bool) $this->evaluate($this->disabled),
        ];
    }

    protected function viewData(): array
    {
        return $this->resolve();
    }
}
