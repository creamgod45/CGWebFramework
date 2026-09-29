<li {!! $component->attributesHtml(['class' => ['cg-tree__item']], ['role', 'data-tree-item']) !!}
    data-component="tree-node" data-tree-item="{{ $component->key() }}"
    {!! $component->interactionAttributes() !!}>
    <div class="cg-tree__row">
        <span class="cg-tree__spacer" aria-hidden="true"></span>
        @if($icon !== null){!! $icon->toHtml() !!}@endif
        @if($url !== null && ! $disabled)
            <a class="cg-tree__label" href="{{ $url }}">{{ $label }}</a>
        @else
            <span class="cg-tree__label">{{ $label }}</span>
        @endif
        @if($description !== null)<span class="cg-tree__description">{{ $description }}</span>@endif
    </div>
    @if(! $children->isEmpty())
        <ul class="cg-tree__group" role="group">{!! $children->toHtml() !!}</ul>
    @endif
</li>
