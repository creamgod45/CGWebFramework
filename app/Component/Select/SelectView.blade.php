<div class="cg-field @if($error) has-error @endif" data-field="{{ $name }}">
    @if($labelComponent !== null)
        {!! $labelComponent->toHtml() !!}
    @endif

    <select {!! $component->attributesHtml([
                  'class' => ['cg-field__control', 'cg-select'],
                  'id' => $id,
                  'name' => $htmlName,
                  'multiple' => $multiple,
                  'required' => $required,
                  'disabled' => $disabled,
                  'aria-invalid' => $error ? 'true' : null,
                  'aria-describedby' => $describedBy ?: null,
              ], ['id', 'name', 'multiple', 'required', 'disabled', 'readonly', 'aria-invalid', 'aria-describedby']) !!}
              data-component="select"
              {!! $component->interactionAttributes() !!}>
        @if($placeholder !== null && ! $multiple)
            <option value="" @selected(in_array('', $selectedValues, true)) @disabled($required)>{{ $placeholder }}</option>
        @endif
        @foreach($options as $option)
            @if(isset($option['options']))
                <optgroup label="{{ $option['label'] }}">
                    @foreach($option['options'] as $nestedOption)
                        <option value="{{ $nestedOption['value'] }}" @selected(in_array($nestedOption['value'], $selectedValues, true))>{{ $nestedOption['label'] }}</option>
                    @endforeach
                </optgroup>
            @else
                <option value="{{ $option['value'] }}" @selected(in_array($option['value'], $selectedValues, true))>{{ $option['label'] }}</option>
            @endif
        @endforeach
    </select>

    @if($helperText)
        <p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>
    @endif
    @if($error)
        <p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>
    @endif
</div>
