<li {!! $component->attributesHtml(['class' => ['cg-navigation__item']], ['data-component']) !!}
    data-component="navigation-item" {!! $component->interactionAttributes() !!}>
    @if($url !== null && ! $disabled)
        <a class="cg-navigation__link" href="{{ $url }}" @if($current) aria-current="page" @endif>
            @if($icon !== null){!! $icon->toHtml() !!}@endif
            <span>{{ $label }}</span>
        </a>
    @else
        <span class="cg-navigation__link @if($disabled) is-disabled @endif"
              @if($current) aria-current="page" @endif @if($disabled) aria-disabled="true" @endif>
            @if($icon !== null){!! $icon->toHtml() !!}@endif
            <span>{{ $label }}</span>
        </span>
    @endif
</li>
