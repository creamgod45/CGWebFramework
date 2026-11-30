<source {!! $component->attributesHtml([], ['src', 'type']) !!} src="{{ $source }}" @if($type !== null) type="{{ $type }}" @endif>
