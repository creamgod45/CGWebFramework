<button {!! $component->attributesHtml(['class' => [
            'cg-action',
            'cg-button',
            'cg-action--'.$variant,
            'cg-action--'.$color,
            'cg-action--'.$size,
            'cg-action--icon-only' => $iconOnly,
        ]]) !!}
        data-component="button" type="{{ $buttonType }}"
        @if($name !== null) name="{{ $name }}" @endif
        @if($value !== null) value="{{ is_bool($value) ? ($value ? '1' : '0') : $value }}" @endif
        @if($disabled) disabled aria-disabled="true" @endif
        @if($iconOnly) aria-label="{{ $accessibleLabel }}" @endif
        @if(! $disabled){!! $component->interactionAttributes() !!}@endif>
    @if($icon !== null && $iconPosition === 'before')
        {!! $icon->toHtml() !!}
    @endif

    <span class="cg-action__label @if($iconOnly) cg-visually-hidden @endif">{{ $label }}</span>

    @if($icon !== null && $iconPosition === 'after')
        {!! $icon->toHtml() !!}
    @endif
</button>
