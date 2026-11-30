<?php

namespace Cg\ComponentFramework\Component\Label;

use Cg\ComponentFramework\Component\Component;
use Closure;
use Illuminate\Contracts\Support\Htmlable;

class Label extends Component
{
    protected string $view = 'cg-component::Label.LabelView';

    protected string|Htmlable|Closure $content;

    protected ?string $for = null;

    protected bool $required = false;

    protected bool $visuallyHidden = false;

    final protected function __construct(string|Htmlable|Closure $content, ?string $for = null)
    {
        $this->content = $content;
        $this->for = $for;
    }

    public static function make(string|Htmlable|Closure $content, ?string $for = null): static
    {
        return new static($content, $for);
    }

    public function for(?string $id): static
    {
        $this->for = $id;

        return $this;
    }

    public function required(bool $condition = true): static
    {
        $this->required = $condition;

        return $this;
    }

    public function visuallyHidden(bool $condition = true): static
    {
        $this->visuallyHidden = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        return [
            'content' => $this->evaluate($this->content),
            'for' => $this->for,
            'required' => $this->required,
            'visuallyHidden' => $this->visuallyHidden,
        ];
    }
}
