<svg {!! $component->attributesHtml(['class' => ['cg-icon', 'cg-icon--'.$size]]) !!}
     data-component="icon" data-icon="{{ $name }}"
     viewBox="{{ $definition['viewBox'] }}" fill="none" stroke="currentColor"
     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
     focusable="false"
     @if($label === null) aria-hidden="true" @else role="img" aria-label="{{ $label }}" @endif
     {!! $component->interactionAttributes() !!}>
    @foreach($definition['paths'] as $path)
        <path d="{{ $path }}" />
    @endforeach
</svg>
