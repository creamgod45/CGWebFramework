<figure {!! $component->attributesHtml(['class' => [
           'cg-quote', 'cg-quote--'.$alignment, 'cg-quote--'.$size,
       ]], ['data-component']) !!}
        data-component="quote" {!! $component->interactionAttributes() !!}>
    <blockquote class="cg-quote__body">
        <span class="cg-quote__mark" aria-hidden="true">“</span>
        <div class="cg-quote__content">{{ $content }}</div>
    </blockquote>
    @if($author !== null || $sourceTitle !== null)
        <figcaption class="cg-quote__caption">
            @if($author !== null)<span class="cg-quote__author">{{ $author }}</span>@endif
            @if($author !== null && $sourceTitle !== null)<span aria-hidden="true"> — </span>@endif
            @if($sourceTitle !== null)
                <cite class="cg-quote__source">
                    @if($sourceUrl !== null)<a href="{{ $sourceUrl }}">{{ $sourceTitle }}</a>@else{{ $sourceTitle }}@endif
                </cite>
            @endif
        </figcaption>
    @endif
</figure>
