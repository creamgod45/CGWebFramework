<div class="cg-field cg-toggle-field @if($inline) cg-toggle-field--inline @endif @if($error) has-error @endif"
     data-field="{{ $name }}" data-toggle>
    @if($uncheckedValue !== null)
        <input type="hidden" name="{{ $name }}"
               value="{{ is_bool($uncheckedValue) ? ($uncheckedValue ? '1' : '0') : $uncheckedValue }}"
               @disabled($disabled)>
    @endif

    <div class="cg-toggle__row">
        <input {!! $component->attributesHtml([
                   'class' => ['cg-toggle__input'],
                   'type' => 'checkbox',
                   'id' => $id,
                   'name' => $name,
                   'value' => is_bool($value) ? ($value ? '1' : '0') : $value,
                   'checked' => $checked,
                   'required' => $required,
                   'disabled' => $disabled,
                   'role' => 'switch',
                   'aria-readonly' => $readOnly ? 'true' : null,
                   'aria-invalid' => $error ? 'true' : null,
                   'aria-describedby' => $describedBy ?: null,
               ], [
                   'type', 'id', 'name', 'value', 'checked', 'required', 'disabled', 'readonly',
                   'role', 'aria-readonly', 'aria-invalid', 'aria-describedby',
               ]) !!}
               data-component="toggle" @if($readOnly) data-toggle-readonly @endif
               {!! $component->interactionAttributes() !!}>
        <label class="cg-toggle__track cg-toggle__track--{{ $color }} cg-toggle__track--{{ $size }}"
               for="{{ $id }}" aria-hidden="true">
            <span class="cg-toggle__thumb"></span>
        </label>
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
