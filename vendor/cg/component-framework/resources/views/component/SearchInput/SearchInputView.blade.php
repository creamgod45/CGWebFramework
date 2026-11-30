<div class="cg-field @if($error) has-error @endif" data-field="{{ $name }}">
    @if($labelComponent !== null)
        {!! $labelComponent->toHtml() !!}
    @endif

    <div class="cg-search-input" data-search-input>
        <div class="cg-search-input__field">
            <span class="cg-search-input__icon" aria-hidden="true">
                {!! \Cg\ComponentFramework\Component\Icon\Icon::make('search')->size('sm')->toHtml() !!}
            </span>
            <input {!! $component->attributesHtml([
                       'class' => ['cg-field__control', 'cg-search-input__control'],
                       'type' => 'search',
                       'id' => $id,
                       'name' => $name,
                       'value' => is_bool($value) ? ($value ? '1' : '0') : $value,
                       'placeholder' => $placeholder,
                       'autocomplete' => $autocomplete,
                       'minlength' => $minLength,
                       'maxlength' => $maxLength,
                       'inputmode' => $inputMode,
                       'required' => $required,
                       'disabled' => $disabled,
                       'readonly' => $readOnly,
                       'aria-invalid' => $error ? 'true' : null,
                       'aria-describedby' => $describedBy ?: null,
                   ], ['type', 'id', 'name', 'value', 'required', 'disabled', 'readonly', 'aria-invalid', 'aria-describedby']) !!}
                   data-component="search-input"
                   {!! $component->interactionAttributes() !!}>

            @if($clearable && ! $disabled && ! $readOnly)
                <button type="button" class="cg-search-input__clear" data-search-clear
                        aria-label="{{ $clearLabel }}" @if(blank($value)) hidden @endif>×</button>
            @endif
        </div>

        @if($submitLabel !== null)
            <button type="submit" class="cg-search-input__submit" @disabled($disabled)>
                {!! \Cg\ComponentFramework\Component\Icon\Icon::make('search')->size('sm')->toHtml() !!}
                <span>{{ $submitLabel }}</span>
            </button>
        @endif
    </div>

    @if($helperText)
        <p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>
    @endif
    @if($error)
        <p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>
    @endif
</div>
