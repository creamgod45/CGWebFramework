<div {!! $component->attributesHtml(['class' => ['cg-floating-root', 'cg-popover-root']], [
          'data-component', 'data-floating', 'data-floating-placement', 'data-floating-align',
          'data-floating-offset', 'data-floating-state', 'data-floating-open'],
      ) !!}
      data-component="popover" data-floating="popover"
      data-floating-placement="{{ $placement }}" data-floating-align="{{ $align }}"
      data-floating-offset="{{ $offset }}" data-floating-state="{{ $stateKey }}"
      data-floating-open="{{ $open ? 'true' : 'false' }}"
    {!! $component->interactionAttributes() !!}>
    {!! $trigger->toHtml() !!}
    <div class="cg-popover cg-popover--{{ $width }}" id="{{ $popoverId }}"
          role="dialog" data-floating-panel tabindex="-1"
          @if($titleId !== null) aria-labelledby="{{ $titleId }}" @else aria-label="{{ $accessibleLabel }}" @endif
          @if(! $open) hidden @endif>
        @if($titleId !== null)
            <div class="cg-popover__header">
                <div class="cg-popover__title" id="{{ $titleId }}">{{ $title }}</div>
                @if($dismissible)
                    <button type="button" class="cg-popover__close" data-floating-close
                            aria-label="{{ $closeLabel }}">×</button>
                @endif
            </div>
        @elseif($dismissible)
            <button type="button" class="cg-popover__close cg-popover__close--corner"
                    data-floating-close aria-label="{{ $closeLabel }}">×</button>
        @endif
        <div class="cg-popover__content">{!! $content->toHtml() !!}</div>
    </div>
</div>
