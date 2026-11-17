<article {!! $component->attributesHtml(['class' => ['cg-card', 'cg-card--'.$color]]) !!}
         data-component="card"
         @if($component->key() !== null) data-component-key="{{ $component->key() }}" @endif
         {!! $component->interactionAttributes() !!}>
    @if($image !== null)
        <img class="cg-card__image" src="{{ $image }}" alt="" loading="lazy">
    @endif

    <div class="cg-card__header">
        <div class="cg-card__heading">
            @if($title !== null && $title !== '')
                <h{{ $headingLevel }} class="cg-card__title">
                    @if($url !== null)
                        <a href="{{ $url }}">{{ $title }}</a>
                    @else
                        {{ $title }}
                    @endif
                </h{{ $headingLevel }}>
            @endif

            @if($description !== null && $description !== '')
                <div class="cg-card__description">{{ $description }}</div>
            @endif
        </div>

        @if($collapsible)
            <button type="button" class="cg-card__toggle"
                    @if($serverControlledCollapse) data-linker-call="toggle" @else data-state-toggle="collapsed" @endif
                    aria-label="切換內容">⌄</button>
        @endif
    </div>

    <div class="cg-card__content" @if($collapsible) data-state-show="!collapsed" @endif>
        {!! $body->toHtml() !!}
    </div>

    @if(! $actions->getComponents()->isEmpty())
        <footer class="cg-card__actions">
            {!! $actions->toHtml() !!}
        </footer>
    @endif
</article>
