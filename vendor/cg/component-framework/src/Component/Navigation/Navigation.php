<?php

namespace Cg\ComponentFramework\Component\Navigation;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use InvalidArgumentException;

class Navigation extends Component
{
    public const ORIENTATIONS = ['horizontal', 'vertical'];

    protected string $view = 'cg-component::Navigation.NavigationView';

    protected NodeCollection $items;

    protected string $label = '主要導覽';

    protected string $orientation = 'vertical';

    protected bool $single = false;

    final protected function __construct(iterable $items = [])
    {
        $this->items = new NodeCollection($this, NavigationItem::class, $items);
    }

    public static function make(iterable $items = []): static
    {
        return new static($items);
    }

    public function items(iterable $items): static
    {
        $this->items = new NodeCollection($this, NavigationItem::class, $items);

        return $this;
    }

    public function push(NavigationItem $item): static
    {
        $this->items->add($item);

        return $this;
    }

    public function label(string $label): static
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('Navigation accessible label 不可為空。');
        }

        $this->label = $label;

        return $this;
    }

    public function orientation(string $orientation): static
    {
        if (! in_array($orientation, self::ORIENTATIONS, true)) {
            throw new InvalidArgumentException('Navigation orientation 只接受 horizontal 或 vertical。');
        }

        $this->orientation = $orientation;

        return $this;
    }

    public function single(bool $condition = true): static
    {
        $this->single = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        $seenObjects = [];
        $seenKeys = [];
        $currentCount = 0;
        $items = [];

        foreach ($this->items->all() as $item) {
            $items[] = $this->normalizeItem($item, [], $seenObjects, $seenKeys, $currentCount);
        }

        if ($currentCount > 1) {
            throw new InvalidArgumentException('Navigation 只能有一個 current item。');
        }

        return [
            'items' => $items,
            'label' => $this->label,
            'orientation' => $this->orientation,
            'single' => $this->single,
            'groupName' => $this->single ? 'cg-nav-'.substr(hash('xxh128', $this->nodeKey ?? 'instance-'.spl_object_id($this)), 0, 12) : null,
        ];
    }

    private function normalizeItem(
        NavigationItem $component,
        array $ancestors,
        array &$seenObjects,
        array &$seenKeys,
        int &$currentCount,
    ): array {
        $objectId = spl_object_id($component);
        $key = (string) $component->key();

        if (isset($ancestors[$objectId])) {
            throw new InvalidArgumentException("Navigation 偵測到循環 item [{$key}]。");
        }

        if (isset($seenObjects[$objectId]) || isset($seenKeys[$key])) {
            throw new InvalidArgumentException("Navigation 全樹有重複 item key [{$key}]。");
        }

        $ancestors[$objectId] = true;
        $seenObjects[$objectId] = true;
        $seenKeys[$key] = true;
        $resolved = $component->resolve();
        $children = [];
        $containsCurrent = false;

        foreach ($component->getChildren()->all() as $child) {
            if (! $child->isVisible()) {
                continue;
            }

            $normalized = $this->normalizeItem($child, $ancestors, $seenObjects, $seenKeys, $currentCount);
            $containsCurrent = $containsCurrent || $normalized['current'] || $normalized['containsCurrent'];
            $children[] = $normalized;
        }

        if ($children !== [] && $resolved['url'] !== null) {
            throw new InvalidArgumentException("Navigation branch [{$key}] 不可同時設定 URL。");
        }

        if ($children !== [] && $resolved['current']) {
            throw new InvalidArgumentException("Navigation branch [{$key}] 不可設為 current。");
        }

        if ($children !== [] && $resolved['disabled']) {
            throw new InvalidArgumentException("Navigation branch [{$key}] 不可設為 disabled。");
        }

        if ($resolved['current']) {
            if ($resolved['disabled']) {
                throw new InvalidArgumentException("Navigation disabled item [{$key}] 不可設為 current。");
            }

            $currentCount++;
        }

        return array_merge($resolved, [
            'component' => $component,
            'key' => $key,
            'children' => $children,
            'containsCurrent' => $containsCurrent,
            'expanded' => $resolved['expanded'] || $containsCurrent,
        ]);
    }
}
