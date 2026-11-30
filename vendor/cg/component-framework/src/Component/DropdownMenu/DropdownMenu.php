<?php

namespace Cg\ComponentFramework\Component\DropdownMenu;

use Cg\ComponentFramework\Component\Action\Action;
use Cg\ComponentFramework\Component\Contracts\ActionComponent;
use Cg\ComponentFramework\Component\Icon\Icon;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/** 原生 details disclosure；選單開關不需要自訂 JavaScript。 */
class DropdownMenu extends Action
{
    public const PLACEMENTS = ['start', 'end'];

    public const WIDTHS = ['sm', 'md', 'lg'];

    protected string $view = 'cg-component::DropdownMenu.DropdownMenuView';

    protected NodeCollection $actions;

    protected string $placement = 'start';

    protected string $width = 'md';

    protected bool $open = false;

    final protected function __construct(string|Htmlable|Closure $label, iterable $actions = [])
    {
        parent::__construct($label);
        $this->actions = new NodeCollection($this, ActionComponent::class, $actions);
        $this->icon = Icon::make('chevron-down')->size('sm');
        $this->iconPosition = 'after';
        $this->color = 'neutral';
        $this->variant = 'outline';
    }

    public static function make(string|Htmlable|Closure $label, iterable $actions = []): static
    {
        return new static($label, $actions);
    }

    public function actions(iterable $actions): static
    {
        $this->actions = new NodeCollection($this, ActionComponent::class, $actions);

        return $this;
    }

    public function push(ActionComponent $action): static
    {
        $this->actions->add($action);

        return $this;
    }

    public function placement(string $placement): static
    {
        if (! in_array($placement, self::PLACEMENTS, true)) {
            throw new InvalidArgumentException('DropdownMenu placement 只接受 start 或 end。');
        }

        $this->placement = $placement;

        return $this;
    }

    public function width(string $width): static
    {
        if (! in_array($width, self::WIDTHS, true)) {
            throw new InvalidArgumentException('DropdownMenu width 可用：'.implode(', ', self::WIDTHS).'。');
        }

        $this->width = $width;

        return $this;
    }

    public function open(bool $condition = true): static
    {
        $this->open = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        return $this->actionViewData() + [
            'actions' => $this->actions,
            'placement' => $this->placement,
            'width' => $this->width,
            'open' => $this->open,
        ];
    }
}
