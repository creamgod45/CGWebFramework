<figure {!! $component->attributesHtml(['class' => ['cg-sound']], ['data-component']) !!}
        data-component="sound" {!! $component->interactionAttributes() !!}>
    @if($showLabel)
        <figcaption class="cg-sound__label">
            {!! \Cg\ComponentFramework\Component\Icon\Icon::make('audio')->size('sm')->toHtml() !!}
            <span>{{ $label }}</span>
        </figcaption>
    @endif
    <audio class="cg-sound__control" controls aria-label="{{ $label }}" preload="{{ $preload }}"
           @if($crossOrigin !== null) crossorigin="{{ $crossOrigin }}" @endif
           @if($muted) muted @endif @if($loop) loop @endif>
        @foreach($sources as $source)
            <source {!! $source['component']->attributesHtml([], ['src', 'type']) !!}
                    src="{{ $source['source'] }}" @if($source['type'] !== null) type="{{ $source['type'] }}" @endif>
        @endforeach
        @foreach($tracks as $track)
            <track {!! $track['component']->attributesHtml([], ['src', 'kind', 'label', 'srclang', 'default']) !!}
                   src="{{ $track['source'] }}" kind="{{ $track['kind'] }}" label="{{ $track['label'] }}"
                   @if($track['language'] !== null) srclang="{{ $track['language'] }}" @endif
                   @if($track['default']) default @endif>
        @endforeach
        {{ __('Your browser does not support embedded audio.') }}
    </audio>
    @if($hasTranscript)
        <details class="cg-sound__transcript" @if($transcriptOpen) open @endif>
            <summary>{{ $transcriptLabel }}</summary>
            <div class="cg-sound__transcript-content">{!! $transcript->toHtml() !!}</div>
        </details>
    @endif
</figure>
