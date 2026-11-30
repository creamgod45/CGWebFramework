<?php

namespace Cg\ComponentFramework\Component\Separator;

use Cg\ComponentFramework\Component\Component;
use Closure;
use InvalidArgumentException;

class Separator extends Component
{
    public const ORIENTATIONS = ['horizontal', 'vertical'];

    protected string $view = 'cg-component::Separator.SeparatorView';

    protected string $orientation = 'horizontal';

    protected string|Closure|null $label = null;

    final protected function __construct(string|Closure|null $label = null)
    {
        $this->label = $label;
    }

    public static function make(string|Closure|null $label = null): static
    {
        return new static($label);
    }

    public function orientation(string $orientation): static
    {
        if (! in_array($orientation, self::ORIENTATIONS, true)) {
            throw new InvalidArgumentException('Separator orientation 只接受 horizontal 或 vertical。');
        }

        if ($orientation === 'vertical' && $this->label !== null) {
            throw new InvalidArgumentException('垂直 Separator 不支援 label。');
        }

        $this->orientation = $orientation;

        return $this;
    }

    protected function viewData(): array
    {
        return [
            'label' => $this->evaluate($this->label),
            'orientation' => $this->orientation,
        ];
    }
}
