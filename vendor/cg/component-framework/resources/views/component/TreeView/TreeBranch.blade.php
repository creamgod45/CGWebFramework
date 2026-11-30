@foreach($nodes as $position => $node)
    @php
        $hasChildren = $node['children'] !== [];
    @endphp
    <li {!! $node['component']->attributesHtml(
            ['class' => ['cg-tree__item', 'is-selected' => $node['selected'], 'is-disabled' => $node['disabled']]],
            ['id', 'role', 'tabindex', 'data-tree-item', 'aria-level', 'aria-posinset', 'aria-setsize',
             'aria-expanded', 'aria-selected', 'aria-disabled'],
        ) !!}
        id="{{ $domId }}-item-{{ $node['key'] }}" role="treeitem"
        data-tree-item="{{ $node['key'] }}" aria-level="{{ $level }}"
        aria-posinset="{{ $position + 1 }}" aria-setsize="{{ count($nodes) }}"
        tabindex="{{ $node['key'] === $focusKey ? '0' : '-1' }}"
        @if($hasChildren) aria-expanded="{{ $node['expanded'] ? 'true' : 'false' }}" @endif
        @if($selectionMode !== 'none') aria-selected="{{ $node['selected'] ? 'true' : 'false' }}" @endif
        @if($node['disabled']) aria-disabled="true" @endif
        {!! $node['component']->interactionAttributes() !!}>
        <div class="cg-tree__row" data-tree-row>
            @if($hasChildren)
                <button type="button" class="cg-tree__toggle" data-tree-toggle tabindex="-1"
                        aria-label="切換 {{ $node['label'] }}" @disabled($node['disabled'])>
                    <span aria-hidden="true">›</span>
                </button>
            @else
                <span class="cg-tree__spacer" aria-hidden="true"></span>
            @endif

            @if($node['icon'] !== null){!! $node['icon']->toHtml() !!}@endif

            @if($node['url'] !== null && ! $node['disabled'])
                <a class="cg-tree__label" href="{{ $node['url'] }}" tabindex="-1" data-tree-link>{{ $node['label'] }}</a>
            @else
                <span class="cg-tree__label">{{ $node['label'] }}</span>
            @endif

            @if($node['description'] !== null)
                <span class="cg-tree__description">{{ $node['description'] }}</span>
            @endif
        </div>

        @if($hasChildren)
            <ul class="cg-tree__group" role="group" data-tree-group @if(! $node['expanded']) hidden @endif>
                @include('cg-component::TreeView.TreeBranch', [
                    'nodes' => $node['children'],
                    'level' => $level + 1,
                    'focusKey' => $focusKey,
                    'selectionMode' => $selectionMode,
                ])
            </ul>
        @endif
    </li>
@endforeach
