<fieldset {!! $component->attributesHtml(['class' => [
             'cg-fieldset', 'cg-fieldset--columns-'.$columns,
         ]], ['data-component', 'disabled', 'aria-describedby']) !!}
          data-component="field-set" @if($disabled) disabled @endif
          @if($descriptionId !== null) aria-describedby="{{ $descriptionId }}" @endif
          {!! $component->interactionAttributes() !!}>
    <legend @class(['cg-fieldset__legend', 'cg-visually-hidden' => $legendHidden])>{{ $legend }}</legend>
    @if($description !== null)
        <div id="{{ $descriptionId }}" class="cg-fieldset__description">{{ $description }}</div>
    @endif
    <div class="cg-fieldset__content">{!! $components->toHtml() !!}</div>
</fieldset>
