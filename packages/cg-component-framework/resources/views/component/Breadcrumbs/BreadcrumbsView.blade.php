<nav {!! $component->attributesHtml(['class' => ['cg-breadcrumbs']], ['data-component', 'aria-label']) !!}
     data-component="breadcrumbs" aria-label="{{ $label }}"
     {!! $component->interactionAttributes() !!}>
    <ol class="cg-breadcrumbs__list">
        @foreach($items as $item)
            <li {!! $item['component']->attributesHtml(['class' => ['cg-breadcrumbs__item']]) !!}
                {!! $item['component']->interactionAttributes() !!}>
                @if(! $loop->first)
                    <span class="cg-breadcrumbs__separator" aria-hidden="true">{{ $separator }}</span>
                @endif
                @if($item['current'] || $item['url'] === null)
                    <span class="cg-breadcrumbs__current" @if($item['current']) aria-current="page" @endif>
                        @if($item['icon'] !== null){!! $item['icon']->toHtml() !!}@endif
                        <span>{{ $item['label'] }}</span>
                    </span>
                @else
                    <a class="cg-breadcrumbs__link" href="{{ $item['url'] }}">
                        @if($item['icon'] !== null){!! $item['icon']->toHtml() !!}@endif
                        <span>{{ $item['label'] }}</span>
                    </a>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
