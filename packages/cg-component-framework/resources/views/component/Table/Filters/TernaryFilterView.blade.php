<div {!! $component->attributesHtml(['class' => ['cg-field', 'cg-table-filter']]) !!}
     data-component="table-filter" data-filter="{{ $name }}">
    <label class="cg-field__label" for="{{ $inputId }}">{{ $label }}</label>
    <select class="cg-field__control cg-select" id="{{ $inputId }}" name="{{ $inputName }}">
        @foreach($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $optionValue === $current)>{{ $optionLabel }}</option>
        @endforeach
    </select>
</div>
