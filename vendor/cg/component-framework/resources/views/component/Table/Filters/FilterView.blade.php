<div {!! $component->attributesHtml(['class' => ['cg-field', 'cg-choice-field', 'cg-table-filter']]) !!}
     data-component="table-filter" data-filter="{{ $name }}">
    <div class="cg-choice-field__row">
        <input type="checkbox" class="cg-choice-field__control cg-checkbox"
               id="{{ $inputId }}" name="{{ $inputName }}" value="1" @checked($value === true)>
        <label class="cg-field__label" for="{{ $inputId }}">{{ $label }}</label>
    </div>
</div>
