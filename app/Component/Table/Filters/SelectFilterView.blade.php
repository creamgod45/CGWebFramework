<div {!! $component->attributesHtml(['class' => ['cg-field', 'cg-table-filter']]) !!}
     data-component="table-filter" data-filter="{{ $name }}">
    <label class="cg-field__label" for="{{ $inputId }}">{{ $label }}</label>
    <select class="cg-field__control cg-select" id="{{ $inputId }}"
            name="{{ $inputName }}{{ $multiple ? '[]' : '' }}" @if($multiple) multiple @endif>
        @unless($multiple)
            <option value="" @selected($selected === [])>{{ $placeholder }}</option>
        @endunless
        @foreach($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected(in_array((string) $optionValue, $selected, true))>{{ $optionLabel }}</option>
        @endforeach
    </select>
</div>
