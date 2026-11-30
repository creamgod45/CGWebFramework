<div {!! $component->attributesHtml(
         ['class' => ['cg-tree-shell']],
         ['id', 'data-component', 'data-tree', 'data-tree-selection', 'data-tree-selected',
          'data-tree-expanded', 'data-tree-selection-key', 'data-tree-expanded-key'],
     ) !!}
     id="{{ $domId }}" data-component="tree-view" data-tree
     data-tree-selection="{{ $selectionMode }}"
     data-tree-selected="{{ $selectedJson }}" data-tree-expanded="{{ $expandedJson }}"
     data-tree-selection-key="{{ $selectionStateKey }}" data-tree-expanded-key="{{ $expandedStateKey }}"
     {!! $component->interactionAttributes() !!}>
    <ul class="cg-tree" role="tree" aria-label="{{ $label }}"
        @if($selectionMode === 'multiple') aria-multiselectable="true" @endif>
        @include('cg-component::TreeView.TreeBranch', [
            'nodes' => $nodes,
            'level' => 1,
            'focusKey' => $focusKey,
            'selectionMode' => $selectionMode,
        ])
    </ul>
</div>
