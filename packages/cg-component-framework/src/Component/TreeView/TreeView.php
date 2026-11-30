<?php

namespace Cg\ComponentFramework\Component\TreeView;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;

class TreeView extends Component
{
    public const SELECTION_MODES = ['none', 'single', 'multiple'];

    protected string $view = 'cg-component::TreeView.TreeViewView';

    protected NodeCollection $nodes;

    protected string $label = '樹狀導覽';

    protected string $selectionMode = 'single';

    protected string|array|Closure|null $selectedKeys = null;

    protected string|array|Closure|null $expandedKeys = null;

    protected string $selectionStateKey = 'selected';

    protected string $expandedStateKey = 'expanded';

    final protected function __construct(iterable $nodes = [])
    {
        $this->nodes = new NodeCollection($this, TreeNode::class, $nodes);
    }

    public static function make(iterable $nodes = []): static
    {
        return new static($nodes);
    }

    public function nodes(iterable $nodes): static
    {
        $this->nodes = new NodeCollection($this, TreeNode::class, $nodes);

        return $this;
    }

    public function push(TreeNode $node): static
    {
        $this->nodes->add($node);

        return $this;
    }

    public function label(string $label): static
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('TreeView accessible label 不可為空。');
        }

        $this->label = $label;

        return $this;
    }

    public function selection(string $mode): static
    {
        if (! in_array($mode, self::SELECTION_MODES, true)) {
            throw new InvalidArgumentException('TreeView selection 只接受 none、single 或 multiple。');
        }

        $this->selectionMode = $mode;

        return $this;
    }

    public function selected(string|array|Closure|null $keys): static
    {
        $this->selectedKeys = $keys;

        return $this;
    }

    public function expanded(string|array|Closure|null $keys): static
    {
        $this->expandedKeys = $keys;

        return $this;
    }

    public function stateKeys(string $selection, string $expanded): static
    {
        foreach ([$selection, $expanded] as $key) {
            if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
                throw new InvalidArgumentException("TreeView state key 不合法 [{$key}]。");
            }
        }

        if ($selection === $expanded) {
            throw new InvalidArgumentException('TreeView selection 與 expanded state key 不可相同。');
        }

        $this->selectionStateKey = $selection;
        $this->expandedStateKey = $expanded;

        return $this;
    }

    protected function viewData(): array
    {
        $seenKeys = [];
        $known = [];
        $defaultSelected = [];
        $defaultExpanded = [];
        $nodes = [];

        /** @var TreeNode $node */
        foreach ($this->nodes->all() as $node) {
            $nodes[] = $this->normalizeNode(
                $node,
                ancestors: [],
                seenKeys: $seenKeys,
                known: $known,
                defaultSelected: $defaultSelected,
                defaultExpanded: $defaultExpanded,
            );
        }

        $selected = $this->selectionMode === 'none'
            ? []
            : $this->normalizeConfiguredKeys($this->selectedKeys, $defaultSelected, 'selected');
        $expanded = $this->normalizeConfiguredKeys($this->expandedKeys, $defaultExpanded, 'expanded');

        foreach (array_unique(array_merge($selected, $expanded)) as $key) {
            if (! isset($known[$key])) {
                throw new InvalidArgumentException("TreeView 狀態指向不存在的 node [{$key}]。");
            }
        }

        foreach ($selected as $key) {
            if ($known[$key]['disabled']) {
                throw new InvalidArgumentException("TreeView 不可選取 disabled node [{$key}]。");
            }
        }

        if ($this->selectionMode === 'single' && count($selected) > 1) {
            throw new InvalidArgumentException('TreeView single selection 只能有一個 selected node。');
        }

        $expanded = array_values(array_filter(
            array_unique($expanded),
            static fn (string $key): bool => $known[$key]['branch'],
        ));
        $this->expandSelectedPaths($nodes, array_flip($selected), $expanded);
        $expanded = array_values(array_unique($expanded));
        $this->applyState($nodes, array_flip($selected), array_flip($expanded));

        $focusKey = $selected[0] ?? $this->firstEnabledKey($nodes);
        $scope = $this->scopeName();
        $this->renderObject($scope, ['state:read', 'state:write']);

        return [
            'nodes' => $nodes,
            'label' => $this->label,
            'selectionMode' => $this->selectionMode,
            'selectedJson' => json_encode(
                $this->selectionMode === 'single' ? ($selected[0] ?? null) : $selected,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ),
            'expandedJson' => json_encode($expanded, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'selectionStateKey' => $this->selectionStateKey,
            'expandedStateKey' => $this->expandedStateKey,
            'focusKey' => $focusKey,
            'domId' => 'cg-tree-'.$scope,
        ];
    }

    private function normalizeNode(
        TreeNode $node,
        array $ancestors,
        array &$seenKeys,
        array &$known,
        array &$defaultSelected,
        array &$defaultExpanded,
    ): array {
        $objectId = spl_object_id($node);
        $key = (string) $node->key();

        if (isset($ancestors[$objectId])) {
            throw new InvalidArgumentException("TreeView 偵測到循環 node [{$key}]。");
        }

        if (isset($seenKeys[$key])) {
            throw new InvalidArgumentException("TreeView 全樹有重複 node key [{$key}]。");
        }

        $ancestors[$objectId] = true;
        $seenKeys[$key] = true;
        $disabled = $node->isDisabled();
        $children = [];

        /** @var TreeNode $child */
        foreach ($node->getChildren()->all() as $child) {
            if (! $child->isVisible()) {
                continue;
            }

            $children[] = $this->normalizeNode(
                $child,
                $ancestors,
                $seenKeys,
                $known,
                $defaultSelected,
                $defaultExpanded,
            );
        }

        $selected = $node->isSelected();
        $expanded = $node->isExpanded();

        if ($selected) {
            $defaultSelected[] = $key;
        }

        if ($expanded) {
            $defaultExpanded[] = $key;
        }

        $known[$key] = ['disabled' => $disabled, 'branch' => $children !== []];

        return [
            'component' => $node,
            'key' => $key,
            'label' => $node->getLabel(),
            'description' => $node->getDescription(),
            'icon' => $node->getIcon(),
            'url' => $node->getUrl(),
            'disabled' => $disabled,
            'selected' => false,
            'expanded' => false,
            'children' => $children,
        ];
    }

    /** @return array<int, string> */
    private function normalizeConfiguredKeys(string|array|Closure|null $configured, array $defaults, string $name): array
    {
        $keys = $configured === null ? $defaults : $this->evaluate($configured);

        if ($keys !== null && ! is_string($keys) && ! is_array($keys)) {
            throw new InvalidArgumentException("TreeView {$name} keys 必須是字串、字串陣列或 null。");
        }

        $keys = $keys === null ? [] : (array) $keys;

        foreach ($keys as $key) {
            if (! is_string($key) || ! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
                throw new InvalidArgumentException("TreeView {$name} keys 必須是合法字串。");
            }
        }

        return array_values(array_unique($keys));
    }

    private function expandSelectedPaths(array $nodes, array $selected, array &$expanded): bool
    {
        $containsSelection = false;

        foreach ($nodes as $node) {
            $childContainsSelection = $this->expandSelectedPaths($node['children'], $selected, $expanded);

            if ($childContainsSelection && $node['children'] !== []) {
                $expanded[] = $node['key'];
            }

            $containsSelection = $containsSelection || isset($selected[$node['key']]) || $childContainsSelection;
        }

        return $containsSelection;
    }

    private function applyState(array &$nodes, array $selected, array $expanded): void
    {
        foreach ($nodes as &$node) {
            $node['selected'] = isset($selected[$node['key']]);
            $node['expanded'] = isset($expanded[$node['key']]);
            $this->applyState($node['children'], $selected, $expanded);
        }

        unset($node);
    }

    private function firstEnabledKey(array $nodes): ?string
    {
        foreach ($nodes as $node) {
            if (! $node['disabled']) {
                return $node['key'];
            }

            $child = $node['expanded'] ? $this->firstEnabledKey($node['children']) : null;

            if ($child !== null) {
                return $child;
            }
        }

        return null;
    }

    private function scopeName(): string
    {
        $seed = $this->nodeKey ?? 'instance-'.spl_object_id($this);

        return 'tree-'.Str::lower(substr(hash('xxh128', $seed), 0, 12));
    }
}
