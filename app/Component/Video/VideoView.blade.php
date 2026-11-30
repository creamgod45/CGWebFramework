<video {!! $component->attributesHtml(['class' => ['cg-video']], [
           'data-component', 'aria-label', 'poster', 'preload', 'crossorigin', 'width', 'height',
           'controls', 'autoplay', 'muted', 'loop', 'playsinline',
       ]) !!}
       data-component="video" aria-label="{{ $label }}" preload="{{ $preload }}"
       @if($poster !== null) poster="{{ $poster }}" @endif
       @if($crossOrigin !== null) crossorigin="{{ $crossOrigin }}" @endif
       @if($width !== null) width="{{ $width }}" @endif @if($height !== null) height="{{ $height }}" @endif
       @if($controls) controls @endif @if($autoplay) autoplay @endif @if($muted) muted @endif
       @if($loop) loop @endif @if($playsInline) playsinline @endif
       {!! $component->interactionAttributes() !!}>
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
    {{ __('Your browser does not support embedded videos.') }}
</video>
