@php($classes = ['cg-visually-hidden', 'cg-visually-hidden--focusable' => $focusable])
@if($tag === 'div')
    <div {!! $component->attributesHtml(['class' => $classes]) !!} data-component="visually-hidden"
         {!! $component->interactionAttributes() !!}>{{ $content }}</div>
@elseif($tag === 'p')
    <p {!! $component->attributesHtml(['class' => $classes]) !!} data-component="visually-hidden"
       {!! $component->interactionAttributes() !!}>{{ $content }}</p>
@else
    <span {!! $component->attributesHtml(['class' => $classes]) !!} data-component="visually-hidden"
          {!! $component->interactionAttributes() !!}>{{ $content }}</span>
@endif
