<?php

namespace Cg\ComponentFramework\Component\Heading;

use Cg\ComponentFramework\Component\Component;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class Heading extends Component
{
    public const SIZES = ['xs', 'sm', 'md', 'lg', 'xl', '2xl'];

    protected string $view = 'cg-component::Heading.HeadingView';

    protected string|Htmlable|Closure $content;

    protected int $level = 2;

    protected ?string $size = null;

    protected ?string $description = null;

    final protected function __construct(string|Htmlable|Closure $content)
    {
        $this->content = $content;
    }

    public static function make(string|Htmlable|Closure $content): static
    {
        return new static($content);
    }

    public function level(int $level): static
    {
        if ($level < 1 || $level > 6) {
            throw new InvalidArgumentException('Heading level 必須介於 1 到 6。');
        }

        $this->level = $level;

        return $this;
    }

    public function size(?string $size): static
    {
        if ($size !== null && ! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException('Heading size 可用：'.implode(', ', self::SIZES).'。');
        }

        $this->size = $size;

        return $this;
    }

    public function description(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    protected function viewData(): array
    {
        return [
            'content' => $this->evaluate($this->content),
            'level' => $this->level,
            'size' => $this->size ?? match ($this->level) {
                1 => '2xl',
                2 => 'xl',
                3 => 'lg',
                4 => 'md',
                5 => 'sm',
                default => 'xs',
            },
            'description' => $this->description,
        ];
    }
}
