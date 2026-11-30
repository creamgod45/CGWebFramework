@php
    $classes = [
        'cg-action',
        'cg-link',
        'cg-action--'.$variant,
        'cg-action--'.$color,
        'cg-action--'.$size,
        'cg-action--icon-only' => $iconOnly,
        'is-disabled' => $disabled,
    ];
    $linkAttributes = [
        'class' => $classes,
        'download' => $download === false ? null : $download,
    ];
@endphp

@if($disabled)
    <span {!! $component->attributesHtml(['class' => $classes], [
              'data-linker-bind',
              'data-state-set',
              'data-state-toggle',
          ]) !!}
          data-component="link" role="link" aria-disabled="true" tabindex="-1"
          @if($iconOnly) aria-label="{{ $accessibleLabel }}" @endif>
        @if($icon !== null && $iconPosition === 'before') {!! $icon->toHtml() !!} @endif
        <span class="cg-action__label @if($iconOnly) cg-visually-hidden @endif">{{ $label }}</span>
        @if($icon !== null && $iconPosition === 'after') {!! $icon->toHtml() !!} @endif
    </span>
@else
    <a {!! $component->attributesHtml($linkAttributes) !!}
       data-component="link" href="{{ $url }}" target="{{ $target }}"
       @if($rel !== '') rel="{{ $rel }}" @endif
       @if($iconOnly) aria-label="{{ $accessibleLabel }}" @endif
       {!! $component->interactionAttributes() !!}>
        @if($icon !== null && $iconPosition === 'before') {!! $icon->toHtml() !!} @endif
        <span class="cg-action__label @if($iconOnly) cg-visually-hidden @endif">{{ $label }}</span>
        @if($icon !== null && $iconPosition === 'after') {!! $icon->toHtml() !!} @endif
    </a>
@endif
