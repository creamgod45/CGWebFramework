<header class="cg-heading-group" data-component="heading-group">
    <h{{ $level }} {!! $component->attributesHtml(['class' => ['cg-heading', 'cg-heading--'.$size]]) !!}
        data-component="heading"
        {!! $component->interactionAttributes() !!}>{{ $content }}</h{{ $level }}>

    @if($description !== null && $description !== '')
        <p class="cg-heading__description">{{ $description }}</p>
    @endif
</header>
