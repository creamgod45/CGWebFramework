<div {!! $component->attributesHtml(['class' => [
         'cg-skeleton', 'cg-skeleton--'.$shape, 'cg-skeleton--'.$animation,
     ]], ['data-component', 'role', 'aria-label', 'aria-hidden', 'aria-busy']) !!}
     data-component="skeleton"
     @if($decorative) aria-hidden="true" @else role="status" aria-label="{{ $label }}" aria-busy="true" @endif
     {!! $component->interactionAttributes() !!}>
    @if($shape === 'text')
        @for($line = 1; $line <= $lines; $line++)
            <span class="cg-skeleton__block" aria-hidden="true"
                  style="width: {{ $line === $lines && $lines > 1 ? '75%' : $width }}; height: {{ $height }}"></span>
        @endfor
    @else
        <span class="cg-skeleton__block" aria-hidden="true" style="width: {{ $width }}; height: {{ $height }}"></span>
    @endif
</div>
