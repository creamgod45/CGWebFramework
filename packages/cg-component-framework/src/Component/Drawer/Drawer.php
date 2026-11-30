<?php

namespace Cg\ComponentFramework\Component\Drawer;

use Cg\ComponentFramework\Component\Modal\Modal;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class Drawer extends Modal
{
    final protected function __construct(
        string $name,
        string|Htmlable|Closure|null $title = null,
        string $side = 'right',
    ) {
        parent::__construct($name, $title);
        $this->side($side);
    }

    public static function make(
        string $name,
        string|Htmlable|Closure|null $title = null,
        string $side = 'right',
    ): static {
        return new static($name, $title, $side);
    }

    public function side(string $side): static
    {
        if (! in_array($side, ['left', 'right'], true)) {
            throw new InvalidArgumentException('Drawer side 只接受 left 或 right。');
        }

        $this->variant = $side;

        return $this;
    }

    public function variant(string $variant): static
    {
        return $this->side($variant);
    }
}
