<span {!! $component->attributesHtml(['class' => [
          'cg-badge',
          'cg-badge--'.$color,
          'cg-badge--'.$size,
          'cg-badge--rounded' => $rounded,
      ]]) !!}
      data-component="badge"
      {!! $component->interactionAttributes() !!}>
    @if($icon !== null)
        {!! $icon->toHtml() !!}
    @endif
    <span class="cg-badge__label">{{ $label }}</span>
</span>
