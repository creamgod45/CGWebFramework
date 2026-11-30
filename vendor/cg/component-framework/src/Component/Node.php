<?php

namespace Cg\ComponentFramework\Component;

use Cg\ComponentFramework\Component\Concerns\HasAttributes;
use Cg\ComponentFramework\Component\Concerns\HasInteractions;
use Cg\ComponentFramework\Component\Contracts\RenderableNode;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

abstract class Node implements RenderableNode
{
    use HasAttributes;
    use HasInteractions;

    protected ?string $nodeKey = null;

    protected string $view;

    protected bool|Closure $visibility = true;

    /** @var array<string, mixed> */
    protected array $additionalViewData = [];

    /**
     * 不帶參數＝讀取 key；帶參數＝設定 key 並回傳自己（可串接）。
     *
     * @phpstan-return ($key is null ? string|null : static)
     */
    public function key(?string $key = null): static|string|null
    {
        if (func_num_args() === 0) {
            return $this->nodeKey;
        }

        $this->nodeKey = $key;

        return $this;
    }

    public function nodeType(): string
    {
        return Str::kebab(class_basename(static::class));
    }

    public function view(string $view): static
    {
        $this->view = $view;

        return $this;
    }

    public function getView(): string
    {
        return $this->view;
    }

    public function visible(bool|Closure $condition = true): static
    {
        $this->visibility = $condition;

        return $this;
    }

    public function hidden(bool|Closure $condition = true): static
    {
        $this->visibility = $condition instanceof Closure
            ? fn (): bool => ! (bool) $condition($this)
            : ! $condition;

        return $this;
    }

    public function isVisible(): bool
    {
        return (bool) $this->evaluate($this->visibility);
    }

    public function withViewData(array $data): static
    {
        $this->additionalViewData = array_merge($this->additionalViewData, $data);

        return $this;
    }

    public function toView(): View
    {
        return view($this->getView(), array_merge(
            ['node' => $this, 'component' => $this],
            $this->viewData(),
            $this->additionalViewData,
        ));
    }

    public function render(): HtmlString
    {
        return $this->isVisible()
            ? new HtmlString($this->toView()->render())
            : new HtmlString('');
    }

    public function toHtml(): string
    {
        return $this->render()->toHtml();
    }

    /** @return array<string, mixed> */
    protected function viewData(): array
    {
        return [];
    }

    protected function evaluate(mixed $value): mixed
    {
        return $value instanceof Closure ? $value($this) : $value;
    }
}
