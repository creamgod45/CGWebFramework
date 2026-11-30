<?php

namespace Cg\ComponentFramework\Component\ButtonGroup;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Contracts\ActionComponent;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use InvalidArgumentException;

class ButtonGroup extends Component implements ActionComponent
{
    public const ORIENTATIONS = ['horizontal', 'vertical'];

    protected string $view = 'cg-component::ButtonGroup.ButtonGroupView';

    protected NodeCollection $actions;

    protected string $orientation = 'horizontal';

    protected bool $attached = true;

    protected ?string $label = null;

    final protected function __construct(iterable $actions = [])
    {
        $this->actions = new NodeCollection($this, ActionComponent::class, $actions);
    }

    public static function make(iterable $actions = []): static
    {
        return new static($actions);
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

    public function orientation(string $orientation): static
    {
        if (! in_array($orientation, self::ORIENTATIONS, true)) {
            throw new InvalidArgumentException('ButtonGroup orientation 只接受 horizontal 或 vertical。');
        }

        $this->orientation = $orientation;

        return $this;
    }

    public function attached(bool $condition = true): static
    {
        $this->attached = $condition;

        return $this;
    }

    public function label(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getActions(): NodeCollection
    {
        return $this->actions;
    }

    protected function viewData(): array
    {
        return [
            'actions' => $this->getActions(),
            'orientation' => $this->orientation,
            'attached' => $this->attached,
            'label' => $this->label,
        ];
    }
}
