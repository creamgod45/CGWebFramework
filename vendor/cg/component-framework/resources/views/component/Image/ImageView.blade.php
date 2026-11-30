<img {!! $component->attributesHtml(['class' => ['cg-image', 'cg-image--'.$fit]]) !!}
     data-component="image" src="{{ $source }}" alt="{{ $alt }}"
     @if($width !== null) width="{{ $width }}" @endif
     @if($height !== null) height="{{ $height }}" @endif
     loading="{{ $loading }}" decoding="async"
     {!! $component->interactionAttributes() !!}>
