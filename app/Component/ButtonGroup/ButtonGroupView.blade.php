<div {!! $component->attributesHtml(['class' => [
         'cg-button-group',
         'cg-button-group--'.$orientation,
         'cg-button-group--attached' => $attached,
     ]]) !!}
     data-component="button-group" role="group"
     @if($label !== null) aria-label="{{ $label }}" @endif
     {!! $component->interactionAttributes() !!}>
    {!! $actions->toHtml() !!}
</div>
