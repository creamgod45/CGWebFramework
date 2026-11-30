<?php

namespace Cg\ComponentFramework\Component\SkipLink;

use Cg\ComponentFramework\Component\Component;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class SkipLink extends Component
{
    public const POSITIONS = ['start', 'center', 'end'];

    protected string $view = 'cg-component::SkipLink.SkipLinkView';

    protected string $target;

    protected string|Htmlable|Closure $label;

    protected string $position = 'start';

    final protected function __construct(string $target, string|Htmlable|Closure $label)
    {
        $this->target($target);
        $this->label = $label;
    }

    public static function make(string $target, string|Htmlable|Closure $label = '跳至主要內容'): static
    {
        return new static($target, $label);
    }

    public function target(string $target): static
    {
        $target = ltrim($target, '#');

        if (! preg_match('/^[A-Za-z][A-Za-z0-9_:.-]*$/', $target)) {
            throw new InvalidArgumentException("SkipLink target ID 不合法 [{$target}]。");
        }

        $this->target = $target;

        return $this;
    }

    public function label(string|Htmlable|Closure $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function position(string $position): static
    {
        if (! in_array($position, self::POSITIONS, true)) {
            throw new InvalidArgumentException('SkipLink position 只接受 start、center 或 end。');
        }

        $this->position = $position;

        return $this;
    }

    protected function viewData(): array
    {
        $label = $this->evaluate($this->label);

        if (! is_string($label) && ! $label instanceof Htmlable) {
            throw new InvalidArgumentException('SkipLink label 必須是字串或 Htmlable。');
        }

        if (is_string($label) && trim($label) === '') {
            throw new InvalidArgumentException('SkipLink label 不可為空。');
        }

        return [
            'target' => $this->target,
            'label' => $label,
            'position' => $this->position,
        ];
    }
}
