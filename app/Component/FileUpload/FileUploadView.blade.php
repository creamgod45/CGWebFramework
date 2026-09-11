<div class="cg-field cg-file-upload @if($error) has-error @endif" data-field="{{ $name }}">
    @if($labelComponent !== null)
        {!! $labelComponent->toHtml() !!}
    @endif

    <input {!! $component->attributesHtml([
               'class' => ['cg-field__control', 'cg-file-upload__control'],
               'type' => 'file',
               'id' => $id,
               'name' => $htmlName,
               'accept' => $accept,
               'multiple' => $multiple,
               'capture' => $capture,
               'required' => $required,
               'disabled' => $disabled,
               'aria-invalid' => $error ? 'true' : null,
               'aria-describedby' => $describedBy ?: null,
               'data-max-files' => $maxFiles,
               'data-max-size-kb' => $maxSizeKilobytes,
           ], ['type', 'id', 'name', 'value', 'accept', 'multiple', 'capture', 'required', 'disabled', 'readonly', 'aria-invalid', 'aria-describedby']) !!}
           data-component="file-upload"
           {!! $component->interactionAttributes() !!}>

    @if($helperText)
        <p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>
    @endif
    @if($error)
        <p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>
    @endif
</div>
