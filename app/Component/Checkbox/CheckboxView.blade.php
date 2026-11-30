<div class="cg-field cg-choice-field @if($error) has-error @endif" data-field="{{ $name }}">
    @if($uncheckedValue !== null)
        <input type="hidden" name="{{ $name }}" value="{{ is_bool($uncheckedValue) ? ($uncheckedValue ? '1' : '0') : $uncheckedValue }}" @if($disabled) disabled @endif>
    @endif

    <div class="cg-choice-field__row">
        <input {!! $component->attributesHtml([
                   'class' => ['cg-choice-field__control', 'cg-checkbox'],
                   'type' => 'checkbox',
                   'id' => $id,
                   'name' => $name,
                   'value' => is_bool($value) ? ($value ? '1' : '0') : $value,
                   'checked' => $checked,
                   'required' => $required,
                   'disabled' => $disabled,
                   'aria-invalid' => $error ? 'true' : null,
                   'aria-describedby' => $describedBy ?: null,
               ], ['type', 'id', 'name', 'value', 'checked', 'required', 'disabled', 'readonly', 'aria-invalid', 'aria-describedby']) !!}
               data-component="checkbox"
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
