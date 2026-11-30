<?php

namespace Cg\ComponentFramework\Component\Tabs;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Tabs extends Component
{
    public const ORIENTATIONS = ['horizontal', 'vertical'];

    public const ACTIVATIONS = ['automatic', 'manual'];

    protected string $view = 'cg-component::Tabs.TabsView';

    protected NodeCollection $tabs;

    protected ?string $activeTab = null;

    protected string $orientation = 'horizontal';

    protected string $activation = 'automatic';

    protected string $label = '頁籤';

    protected string $stateKey = 'activeTab';

    final protected function __construct(iterable $tabs = [])
    {
        $this->tabs = new NodeCollection($this, Tab::class, $tabs);
    }

    public static function make(iterable $tabs = []): static
    {
        return new static($tabs);
    }

    public function tabs(iterable $tabs): static
    {
        $this->tabs = new NodeCollection($this, Tab::class, $tabs);

        return $this;
    }

    public function push(Tab $tab): static
    {
        $this->tabs->add($tab);

        return $this;
    }

    public function active(?string $key): static
    {
        $this->activeTab = $key;

        return $this;
    }

    public function orientation(string $orientation): static
    {
        if (! in_array($orientation, self::ORIENTATIONS, true)) {
            throw new InvalidArgumentException('Tabs orientation 只接受 horizontal 或 vertical。');
        }

        $this->orientation = $orientation;

        return $this;
    }

    public function activation(string $activation): static
    {
        if (! in_array($activation, self::ACTIVATIONS, true)) {
            throw new InvalidArgumentException('Tabs activation 只接受 automatic 或 manual。');
        }

        $this->activation = $activation;

        return $this;
    }

    public function label(string $label): static
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('Tabs accessible label 不可為空。');
        }

        $this->label = $label;

        return $this;
    }

    public function stateKey(string $key): static
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("Tabs state key 不合法 [{$key}]。");
        }

        $this->stateKey = $key;

        return $this;
    }

    public function getTabs(): NodeCollection
    {
        return $this->tabs;
    }

    protected function viewData(): array
    {
        /** @var array<int, Tab> $tabComponents */
        $tabComponents = $this->tabs->all();
        $tabs = array_map(static fn (Tab $tab): array => [
            'component' => $tab,
            'key' => $tab->key(),
            'label' => $tab->getLabel(),
            'icon' => $tab->getIcon(),
            'content' => $tab->getContent(),
            'disabled' => $tab->isDisabled(),
        ], $tabComponents);
        $enabled = array_values(array_filter($tabs, static fn (array $tab): bool => ! $tab['disabled']));
        $active = $this->activeTab ?? (($enabled[0] ?? null)['key'] ?? null);

        if ($active !== null) {
            $activeItem = collect($tabs)->first(static fn (array $tab): bool => $tab['key'] === $active);

            if ($activeItem === null) {
                throw new InvalidArgumentException("Tabs active key [{$active}] 不存在。");
            }

            if ($activeItem['disabled']) {
                throw new InvalidArgumentException("Tabs active key [{$active}] 不可指向 disabled tab。");
            }
        }

        $scope = $this->scopeName();
        $this->renderObject($scope, ['state:read', 'state:write']);

        return [
            'tabs' => $tabs,
            'activeTab' => $active,
            'orientation' => $this->orientation,
            'activation' => $this->activation,
            'label' => $this->label,
            'stateKey' => $this->stateKey,
            'domId' => 'cg-tabs-'.$scope,
        ];
    }

    private function scopeName(): string
    {
        $seed = $this->nodeKey ?? 'instance-'.spl_object_id($this);

        return 'tabs-'.Str::lower(substr(hash('xxh128', $seed), 0, 12));
    }
}
