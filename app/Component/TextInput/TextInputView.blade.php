<div class="cg-field @if($error) has-error @endif" data-field="{{ $name }}">
    @if($labelComponent !== null)
        {!! $labelComponent->toHtml() !!}
    @endif

    <input {!! $component->attributesHtml([
               'class' => ['cg-field__control', 'cg-text-input'],
               'type' => $inputType,
               'id' => $id,
               'name' => $name,
               'value' => is_bool($value) ? ($value ? '1' : '0') : $value,
               'placeholder' => $placeholder,
               'autocomplete' => $autocomplete,
               'min' => $min,
               'max' => $max,
               'step' => $step,
               'minlength' => $minLength,
               'maxlength' => $maxLength,
               'inputmode' => $inputMode,
               'required' => $required,
               'disabled' => $disabled,
               'readonly' => $readOnly,
               'aria-invalid' => $error ? 'true' : null,
               'aria-describedby' => $describedBy ?: null,
           ], ['type', 'id', 'name', 'value', 'required', 'disabled', 'readonly', 'aria-invalid', 'aria-describedby']) !!}
           data-component="text-input"
           {!! $component->interactionAttributes() !!}>

    @if($helperText)
        <p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>
    @endif
    @if($error)
        <p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>
    @endif
</div>
