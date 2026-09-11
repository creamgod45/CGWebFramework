<a {!! $component->attributesHtml(['class' => ['cg-skip-link', 'cg-skip-link--'.$position]], [
        'data-component', 'data-skip-link', 'href',
    ]) !!}
   data-component="skip-link" data-skip-link="{{ $target }}" href="#{{ $target }}"
   {!! $component->interactionAttributes() !!}>{{ $label }}</a>
