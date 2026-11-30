<?php

namespace Cg\ComponentFramework\Component\VisuallyHidden;

use Cg\ComponentFramework\Component\Component;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class VisuallyHidden extends Component
{
    public const TAGS = ['span', 'div', 'p'];

    protected string $view = 'cg-component::VisuallyHidden.VisuallyHiddenView';

    protected string|Htmlable|Closure $content;

    protected string $tag = 'span';

    protected bool $focusable = false;

    final protected function __construct(string|Htmlable|Closure $content)
    {
        $this->content = $content;
    }

    public static function make(string|Htmlable|Closure $content): static
    {
        return new static($content);
    }

    public function as(string $tag): static
    {
        if (! in_array($tag, self::TAGS, true)) {
            throw new InvalidArgumentException('VisuallyHidden tag 只接受 span、div 或 p。');
        }

        $this->tag = $tag;

        return $this;
    }

    public function focusable(bool $condition = true): static
    {
        $this->focusable = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        $content = $this->evaluate($this->content);

        if (! is_string($content) && ! $content instanceof Htmlable) {
            throw new InvalidArgumentException('VisuallyHidden content 必須是字串或 Htmlable。');
        }

        if (is_string($content) && trim($content) === '') {
            throw new InvalidArgumentException('VisuallyHidden content 不可為空。');
        }

        return [
            'content' => $content,
            'tag' => $this->tag,
            'focusable' => $this->focusable,
        ];
    }
}
