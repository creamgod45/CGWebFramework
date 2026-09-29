<span {!! $component->attributesHtml(['class' => ['cg-floating-root', 'cg-tooltip-root']], [
          'data-component', 'data-floating', 'data-floating-placement', 'data-floating-align',
          'data-floating-offset', 'data-floating-delay',
      ]) !!}
      data-component="tooltip" data-floating="tooltip"
      data-floating-placement="{{ $placement }}" data-floating-align="center"
      data-floating-offset="{{ $offset }}" data-floating-delay="{{ $delay }}"
      {!! $component->interactionAttributes() !!}>
    {!! $trigger->toHtml() !!}
    <span class="cg-tooltip" id="{{ $tooltipId }}" role="tooltip" data-floating-panel hidden>{{ $content }}</span>
</span>
