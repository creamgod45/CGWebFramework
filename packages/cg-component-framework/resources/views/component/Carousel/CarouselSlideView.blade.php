<article {!! $component->attributesHtml(['class' => ['cg-carousel__slide']], ['data-component', 'data-carousel-slide']) !!}
         data-component="carousel-slide" data-carousel-slide="{{ $component->key() }}"
         {!! $component->interactionAttributes() !!}>
    <div class="cg-carousel__media">{!! $content->toHtml() !!}</div>
    @if($title !== null || $description !== null)
        <div class="cg-carousel__caption">
            @if($title !== null)<div class="cg-carousel__title">{{ $title }}</div>@endif
            @if($description !== null)<div class="cg-carousel__description">{{ $description }}</div>@endif
        </div>
    @endif
</article>
