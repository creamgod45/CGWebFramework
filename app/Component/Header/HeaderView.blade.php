<header {!! $component->attributesHtml(['class' => [
           'cg-header', 'cg-header--'.$variant,
           'cg-header--sticky' => $sticky,
           'cg-header--bordered' => $bordered,
           'cg-header--compact' => $compact,
       ]], ['data-component']) !!}
        data-component="header" {!! $component->interactionAttributes() !!}>
    <div class="cg-header__inner">
        @if($brand !== null)
            @if($brandUrl !== null)
                <a class="cg-header__brand" href="{{ $brandUrl }}">{{ $brand }}</a>
            @else
                <div class="cg-header__brand">{{ $brand }}</div>
            @endif
        @endif
        @if($hasContent)
            <div class="cg-header__content">{!! $content->toHtml() !!}</div>
        @endif
        @if($hasActions)
            <div class="cg-header__actions">{!! $actions->toHtml() !!}</div>
        @endif
    </div>
</header>
