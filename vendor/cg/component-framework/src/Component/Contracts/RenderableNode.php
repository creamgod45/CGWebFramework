<?php

namespace Cg\ComponentFramework\Component\Contracts;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

interface RenderableNode extends Htmlable
{
    /**
     * 不帶參數＝讀取 key；帶參數＝設定 key 並回傳自己（可串接）。
     *
     * @phpstan-return ($key is null ? string|null : static)
     */
    public function key(?string $key = null): static|string|null;

    public function nodeType(): string;

    public function render(): HtmlString;
}
