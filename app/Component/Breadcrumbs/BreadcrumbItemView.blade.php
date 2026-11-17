@if($current || $url === null)
    <span {!! $component->attributesHtml(['class' => ['cg-breadcrumbs__current']], ['aria-current']) !!}
          @if($current) aria-current="page" @endif {!! $component->interactionAttributes() !!}>
        @if($icon !== null){!! $icon->toHtml() !!}@endif
        <span>{{ $label }}</span>
    </span>
@else
    <a {!! $component->attributesHtml(['class' => ['cg-breadcrumbs__link']]) !!} href="{{ $url }}"
       {!! $component->interactionAttributes() !!}>
        @if($icon !== null){!! $icon->toHtml() !!}@endif
        <span>{{ $label }}</span>
    </a>
@endif
