<li {!! $item['component']->attributesHtml(['class' => [
         'cg-list-item', 'is-current' => $item['current'], 'is-disabled' => $item['disabled'],
     ]], ['data-component', 'data-item', 'aria-disabled']) !!}
    data-component="list-item" data-item="{{ $item['key'] }}"
    @if($item['disabled']) aria-disabled="true" @endif>
    @if($item['url'] !== null && ! $item['disabled'])
        <a class="cg-list-item__content" href="{{ $item['url'] }}"
           @if($item['current']) aria-current="page" @endif {!! $item['component']->interactionAttributes() !!}>
    @else
        <span class="cg-list-item__content" @if($item['current']) aria-current="true" @endif
              @if(! $item['disabled']) {!! $item['component']->interactionAttributes() !!} @endif>
    @endif
        @if($item['icon'] !== null)<span class="cg-list-item__icon">{!! $item['icon']->toHtml() !!}</span>@endif
        <span class="cg-list-item__body">
            <span class="cg-list-item__label">{{ $item['label'] }}</span>
            @if($item['description'] !== null)<span class="cg-list-item__description">{{ $item['description'] }}</span>@endif
        </span>
        @if($item['meta'] !== null)<span class="cg-list-item__meta">{{ $item['meta'] }}</span>@endif
    @if($item['url'] !== null && ! $item['disabled'])</a>@else</span>@endif
</li>
