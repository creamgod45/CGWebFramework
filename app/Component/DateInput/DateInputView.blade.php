<div class="cg-field @if($error) has-error @endif" data-field="{{ $name }}">
    @if($labelComponent !== null){!! $labelComponent->toHtml() !!}@endif

    <input {!! $component->attributesHtml([
               'class' => ['cg-field__control', 'cg-date-input'],
               'type' => $mode,
               'id' => $id,
               'name' => $name,
               'value' => $value,
               'min' => $min,
               'max' => $max,
               'step' => $step,
               'autocomplete' => $autocomplete,
               'required' => $required,
               'disabled' => $disabled,
               'readonly' => $readOnly,
               'aria-invalid' => $error ? 'true' : null,
               'aria-describedby' => $describedBy ?: null,
           ], ['type', 'id', 'name', 'value', 'min', 'max', 'step', 'required', 'disabled', 'readonly', 'aria-invalid', 'aria-describedby']) !!}
           data-component="date-input" {!! $component->interactionAttributes() !!}>

    @if($helperText)<p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>@endif
    @if($error)<p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>@endif
</div>
