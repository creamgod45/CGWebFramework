<track {!! $component->attributesHtml([], ['src', 'kind', 'label', 'srclang', 'default']) !!}
       src="{{ $source }}" kind="{{ $kind }}" label="{{ $label }}"
       @if($language !== null) srclang="{{ $language }}" @endif @if($default) default @endif>
