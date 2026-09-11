<?php

namespace App\Component\Contracts;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

interface RenderableNode extends Htmlable
{
    public function key(?string $key = null): static|string|null;

    public function nodeType(): string;

    public function render(): HtmlString;
}
