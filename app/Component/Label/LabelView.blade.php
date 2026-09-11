<label {!! $component->attributesHtml(['class' => [
           'cg-field__label',
           'cg-visually-hidden' => $visuallyHidden,
       ]]) !!}
       @if($for !== null) for="{{ $for }}" @endif
       {!! $component->interactionAttributes() !!}>
    {{ $content }}
    @if($required)
        <span class="cg-field__required" aria-hidden="true">*</span>
    @endif
</label>
