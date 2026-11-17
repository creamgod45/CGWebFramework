@if($label !== null && $label !== '')
    <div {!! $component->attributesHtml(['class' => ['cg-separator', 'cg-separator--labeled']]) !!}
         data-component="separator" role="separator" aria-orientation="horizontal"
         {!! $component->interactionAttributes() !!}>
        <span class="cg-separator__line" aria-hidden="true"></span>
        <span class="cg-separator__label">{{ $label }}</span>
        <span class="cg-separator__line" aria-hidden="true"></span>
    </div>
@elseif($orientation === 'horizontal')
    <hr {!! $component->attributesHtml(['class' => ['cg-separator', 'cg-separator--horizontal']]) !!}
        data-component="separator"
        {!! $component->interactionAttributes() !!}>
@else
    <span {!! $component->attributesHtml(['class' => ['cg-separator', 'cg-separator--vertical']]) !!}
          data-component="separator" role="separator" aria-orientation="vertical"
          {!! $component->interactionAttributes() !!}></span>
@endif
