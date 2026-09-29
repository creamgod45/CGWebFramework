<div class="cg-field cg-choice-field @if($error) has-error @endif" data-field="{{ $name }}">
    <div class="cg-choice-field__row">
        <input {!! $component->attributesHtml([
                   'class' => ['cg-choice-field__control', 'cg-radio-button'],
                   'type' => 'radio',
                   'id' => $id,
                   'name' => $name,
                   'value' => is_bool($value) ? ($value ? '1' : '0') : $value,
                   'checked' => $checked,
                   'required' => $required,
                   'disabled' => $disabled,
                   'aria-invalid' => $error ? 'true' : null,
                   'aria-describedby' => $describedBy ?: null,
               ], ['type', 'id', 'name', 'value', 'checked', 'required', 'disabled', 'readonly', 'aria-invalid', 'aria-describedby']) !!}
               data-component="radio-button"
               {!! $component->interactionAttributes() !!}>
        @if($labelComponent !== null)
            {!! $labelComponent->toHtml() !!}
        @endif
    </div>

    @if($helperText)
        <p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>
    @endif
    @if($error)
        <p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>
    @endif
</div>
