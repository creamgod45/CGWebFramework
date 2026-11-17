<div class="cg-field @if($error) has-error @endif" data-field="{{ $name }}">
    @if($labelComponent !== null)
        {!! $labelComponent->toHtml() !!}
    @endif

    <textarea {!! $component->attributesHtml([
                  'class' => ['cg-field__control', 'cg-text-area'],
                  'id' => $id,
                  'name' => $name,
                  'placeholder' => $placeholder,
                  'rows' => $rows,
                  'minlength' => $minLength,
                  'maxlength' => $maxLength,
                  'required' => $required,
                  'disabled' => $disabled,
                  'readonly' => $readOnly,
                  'aria-invalid' => $error ? 'true' : null,
                  'aria-describedby' => $describedBy ?: null,
              ], ['id', 'name', 'required', 'disabled', 'readonly', 'aria-invalid', 'aria-describedby']) !!}
              data-component="text-area"
              {!! $component->interactionAttributes() !!}>{{ $value }}</textarea>

    @if($helperText)
        <p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>
    @endif
    @if($error)
        <p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>
    @endif
</div>
