<section {!! $component->attributesHtml(['class' => [
            'cg-hero', 'cg-hero--'.$alignment, 'cg-hero--'.$size, 'cg-hero--'.$tone,
            'cg-hero--with-media' => $media !== null,
         ]], ['data-component']) !!}
         data-component="hero" {!! $component->interactionAttributes() !!}>
    <div class="cg-hero__content">
        @if($eyebrow !== null)<div class="cg-hero__eyebrow">{{ $eyebrow }}</div>@endif
        <h{{ $headingLevel }} class="cg-hero__title">{{ $title }}</h{{ $headingLevel }}>
        @if($description !== null)<div class="cg-hero__description">{{ $description }}</div>@endif
        @if($hasBody)<div class="cg-hero__body">{!! $body->toHtml() !!}</div>@endif
        @if($hasActions)
            <div class="cg-hero__actions">{!! $actions->toHtml() !!}</div>
        @endif
    </div>
    @if($media !== null)<div class="cg-hero__media">{!! $media->toHtml() !!}</div>@endif
</section>
