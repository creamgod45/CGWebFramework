<?php

namespace Cg\ComponentFramework\Component\Modal;

use Cg\ComponentFramework\Component\Button\Button;
use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Cg\ComponentFramework\Schema\Actions;
use Cg\ComponentFramework\Support\ModalAttributes;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class Modal extends Component
{
    protected string $view = 'cg-component::Modal.ModalView';

    protected string $name;

    protected string|Htmlable|Closure|null $title;

    protected string|Closure|null $description = null;

    protected ?string $accessibleLabel = null;

    protected string $variant = 'center';

    protected bool $static = false;

    protected ?string $focus = null;

    protected bool $closeButton = true;

    protected NodeCollection $body;

    protected Actions $footer;

    protected function __construct(string $name, string|Htmlable|Closure|null $title = null)
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $name)) {
            throw new InvalidArgumentException("Modal name 不合法 [{$name}]。");
        }

        $this->name = $name;
        $this->title = $title;
        $this->body = new NodeCollection($this);
        $this->footer = Actions::make();
    }

    public static function make(string $name, string|Htmlable|Closure|null $title = null): static
    {
        return new static($name, $title);
    }

    public function body(mixed $body): static
    {
        $this->body = new NodeCollection($this, items: is_iterable($body) ? $body : [$body]);

        return $this;
    }

    public function footer(Actions|iterable $actions): static
    {
        $this->footer = $actions instanceof Actions ? $actions : Actions::make($actions);

        return $this;
    }

    public function description(string|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function label(?string $label): static
    {
        $this->accessibleLabel = $label;

        return $this;
    }

    public function variant(string $variant): static
    {
        if (! in_array($variant, ModalAttributes::VARIANTS, true)) {
            throw new InvalidArgumentException('Modal variant 可用：'.implode(', ', ModalAttributes::VARIANTS).'。');
        }

        $this->variant = $variant;

        return $this;
    }

    public function static(bool $condition = true): static
    {
        $this->static = $condition;

        return $this;
    }

    public function autofocus(?string $selector): static
    {
        $this->focus = $selector;

        return $this;
    }

    public function closeButton(bool $condition = true): static
    {
        $this->closeButton = $condition;

        return $this;
    }

    public function openButton(string|Htmlable|Closure $label): Button
    {
        return Button::make($label)->opensModal($this->name);
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function bodyId(): string
    {
        return 'cg-modal-body-'.Str::slug($this->name);
    }

    public function modalAttributes(): HtmlString
    {
        $title = $this->evaluate($this->title);
        $description = $this->evaluate($this->description);

        return $this->buildModalAttributes($title, $description);
    }

    protected function viewData(): array
    {
        $title = $this->evaluate($this->title);
        $description = $this->evaluate($this->description);

        return [
            'name' => $this->name,
            'title' => $title,
            'description' => $description,
            'titleId' => filled($title) ? 'cg-modal-title-'.Str::slug($this->name) : null,
            'descriptionId' => filled($description) ? 'cg-modal-description-'.Str::slug($this->name) : null,
            'variant' => $this->variant,
            'body' => $this->body,
            'footer' => $this->footer,
            'closeButton' => $this->closeButton,
            'modalAttributes' => $this->buildModalAttributes($title, $description),
            'closeAction' => Button::make('關閉')
                ->icon('x')
                ->iconOnly()
                ->size('sm')
                ->color('neutral')
                ->variant('ghost')
                ->class('cg-modal-close')
                ->closesModal($this->name),
        ];
    }

    private function buildModalAttributes(mixed $title, mixed $description): HtmlString
    {
        $titleId = filled($title) ? 'cg-modal-title-'.Str::slug($this->name) : null;
        $descriptionId = filled($description) ? 'cg-modal-description-'.Str::slug($this->name) : null;

        if ($titleId === null && blank($this->accessibleLabel)) {
            throw new InvalidArgumentException('Modal 必須提供 title 或 accessible label。');
        }

        $attributes = (string) ModalAttributes::modal($this->name, $this->variant, array_filter([
            'static' => $this->static,
            'focus' => $this->focus,
            'labelledby' => $titleId,
            'describedby' => $descriptionId,
        ]));

        if ($titleId === null) {
            $attributes .= ' aria-label="'.e((string) $this->accessibleLabel).'"';
        }

        return new HtmlString($attributes);
    }
}
