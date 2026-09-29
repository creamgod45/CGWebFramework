<?php

use App\Component\Card\Card;
use App\Component\TreeView\TreeNode;
use App\Component\TreeView\TreeView;

it('renders an accessible nested tree and reveals the selected path', function () {
    $tree = TreeView::make([
        TreeNode::make('projects', '專案')
            ->icon('info')
            ->children([
                TreeNode::make('framework', '<Framework>')->children([
                    TreeNode::make('components', '元件')->selected(),
                ]),
                TreeNode::make('website', '網站'),
            ]),
        TreeNode::make('archive', '封存'),
    ])->key('navigation-tree')->label('專案導覽');

    $html = $tree->toHtml();

    expect($html)
        ->toContain('data-component="tree-view"')
        ->toContain('role="tree"')
        ->toContain('aria-label="專案導覽"')
        ->toContain('data-render-blade-object="tree-')
        ->toContain('data-render-allow="state:read state:write"')
        ->toContain('data-tree-item="projects"')
        ->toContain('data-tree-item="framework"')
        ->toContain('data-tree-item="components"')
        ->toContain('aria-level="1"')
        ->toContain('aria-level="2"')
        ->toContain('aria-level="3"')
        ->toMatch('/data-tree-item="projects"[^>]*aria-expanded="true"/')
        ->toMatch('/data-tree-item="framework"[^>]*aria-expanded="true"/')
        ->toMatch('/data-tree-item="components"[^>]*aria-selected="true"/')
        ->toMatch('/data-tree-item="components"[^>]*tabindex="0"/')
        ->toContain('data-icon="info"')
        ->toContain('&lt;Framework&gt;');
});

it('supports multiple and no-selection tree modes', function () {
    $multiple = TreeView::make([
        TreeNode::make('one', '一'),
        TreeNode::make('two', '二'),
    ])->selection('multiple')->selected(['one', 'two'])->stateKeys('checkedNodes', 'openNodes')->toHtml();

    $none = TreeView::make([
        TreeNode::make('read-only', '唯讀'),
    ])->selection('none')->toHtml();

    expect($multiple)
        ->toContain('data-tree-selection="multiple"')
        ->toContain('aria-multiselectable="true"')
        ->toContain('data-tree-selection-key="checkedNodes"')
        ->toContain('data-tree-expanded-key="openNodes"')
        ->toContain('data-tree-selected="[&quot;one&quot;,&quot;two&quot;]"')
        ->and(substr_count($multiple, 'aria-selected="true"'))->toBe(2)
        ->and($none)
        ->toContain('data-tree-selection="none"')
        ->not->toContain('aria-selected=')
        ->not->toContain('aria-multiselectable=');
});

it('renders real navigation links descriptions and disabled nodes safely', function () {
    $html = TreeView::make([
        TreeNode::make('docs', '文件')->description('開發指南')->url('/docs'),
        TreeNode::make('locked', '鎖定')->description('<不可操作>')->url('/locked')->disabled(),
    ])->toHtml();

    expect($html)
        ->toContain('href="/docs"')
        ->toContain('data-tree-link')
        ->toContain('開發指南')
        ->toContain('aria-disabled="true"')
        ->toContain('&lt;不可操作&gt;')
        ->not->toContain('href="/locked"')
        ->and(fn () => TreeNode::make('unsafe', '危險')->url('javascript:alert(1)')->getUrl())
        ->toThrow(InvalidArgumentException::class, 'URL 不安全');
});

it('evaluates each tree node definition once per render', function () {
    $calls = ['label' => 0, 'description' => 0, 'expanded' => 0, 'selected' => 0, 'disabled' => 0];

    TreeView::make([
        TreeNode::make('stable', function () use (&$calls) {
            $calls['label']++;

            return '穩定節點';
        })->description(function () use (&$calls) {
            $calls['description']++;

            return '說明';
        })->expanded(function () use (&$calls) {
            $calls['expanded']++;

            return false;
        })->selected(function () use (&$calls) {
            $calls['selected']++;

            return true;
        })->disabled(function () use (&$calls) {
            $calls['disabled']++;

            return false;
        }),
    ])->toHtml();

    expect($calls)->toBe([
        'label' => 1,
        'description' => 1,
        'expanded' => 1,
        'selected' => 1,
        'disabled' => 1,
    ]);
});

it('detects recursive cycles and duplicate keys across the entire tree', function () {
    $cyclic = TreeNode::make('cycle', '循環');
    $cyclic->push($cyclic);

    $duplicateA = TreeNode::make('a', 'A')->children([
        TreeNode::make('duplicate', '第一個'),
    ]);
    $duplicateB = TreeNode::make('b', 'B')->children([
        TreeNode::make('duplicate', '第二個'),
    ]);

    expect(fn () => TreeView::make([$cyclic])->toHtml())
        ->toThrow(InvalidArgumentException::class, '循環 node [cycle]')
        ->and(fn () => TreeView::make([$duplicateA, $duplicateB])->toHtml())
        ->toThrow(InvalidArgumentException::class, '全樹有重複 node key [duplicate]');
});

it('enforces tree node types selection state and key constraints', function () {
    expect(fn () => TreeView::make([Card::make('不是 TreeNode')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\TreeView\\TreeNode')
        ->and(fn () => TreeNode::make('parent', '父')->children([Card::make('錯誤')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\TreeView\\TreeNode')
        ->and(fn () => TreeNode::make('bad key', '錯誤'))
        ->toThrow(InvalidArgumentException::class, 'TreeNode key 不合法')
        ->and(fn () => TreeView::make()->selection('range'))
        ->toThrow(InvalidArgumentException::class, 'selection')
        ->and(fn () => TreeView::make()->stateKeys('same', 'same'))
        ->toThrow(InvalidArgumentException::class, '不可相同')
        ->and(fn () => TreeView::make([TreeNode::make('one', '一')])->selected('missing')->toHtml())
        ->toThrow(InvalidArgumentException::class, '不存在的 node [missing]')
        ->and(fn () => TreeView::make([
            TreeNode::make('one', '一'),
            TreeNode::make('two', '二'),
        ])->selected(['one', 'two'])->toHtml())
        ->toThrow(InvalidArgumentException::class, 'single selection')
        ->and(fn () => TreeView::make([
            TreeNode::make('locked', '鎖定')->disabled(),
        ])->selected('locked')->toHtml())
        ->toThrow(InvalidArgumentException::class, '不可選取 disabled');
});
