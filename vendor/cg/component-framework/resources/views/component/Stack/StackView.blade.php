<div {!! $component->attributesHtml(['class' => [
         'cg-stack',
         'cg-stack--'.$direction,
         'cg-stack--gap-'.$gap,
         'cg-stack--align-'.$align,
         'cg-stack--justify-'.$justify,
         'cg-stack--wrap' => $wrap,
     ]]) !!}
     data-component="stack"
     {!! $component->interactionAttributes() !!}>
    {!! $components->toHtml() !!}
</div>
