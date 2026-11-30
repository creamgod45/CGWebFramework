<?php

namespace Cg\ComponentFramework\Component\Icon;

use Cg\ComponentFramework\Component\Component;
use Closure;
use InvalidArgumentException;

class Icon extends Component
{
    public const SIZES = ['xs', 'sm', 'md', 'lg', 'xl'];

    protected string $view = 'cg-component::Icon.IconView';

    protected string|Closure $name;

    protected string $size = 'md';

    protected ?string $label = null;

    final protected function __construct(string|Closure $name)
    {
        $this->name = $name;
    }

    public static function make(string|Closure $name): static
    {
        return new static($name);
    }

    public function size(string $size): static
    {
        if (! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException('Icon size 可用：'.implode(', ', self::SIZES).'。');
        }

        $this->size = $size;

        return $this;
    }

    /** null 代表裝飾圖示，非 null 代表有語意的圖片。 */
    public function label(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getName(): string
    {
        return (string) $this->evaluate($this->name);
    }

    protected function viewData(): array
    {
        return [
            'definition' => IconRegistry::get($this->getName()),
            'name' => $this->getName(),
            'size' => $this->size,
            'label' => $this->label,
        ];
    }
}
