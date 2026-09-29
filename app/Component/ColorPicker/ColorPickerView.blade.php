<div class="cg-field @if($error) has-error @endif" data-field="{{ $name }}" data-color-picker
     data-color-uppercase="{{ $uppercase ? 'true' : 'false' }}"
     {!! $component->interactionAttributes() !!}>
    @if($labelComponent !== null)
        {!! $labelComponent->toHtml() !!}
    @endif

    <div class="cg-color-picker__row">
        <input {!! $component->attributesHtml([
                   'class' => ['cg-color-picker__control'],
                   'type' => 'color',
                   'id' => $id,
                   'value' => $value,
                   'required' => $required,
                   'disabled' => $disabled || $readOnly,
                   'aria-readonly' => $readOnly ? 'true' : null,
                   'aria-invalid' => $error ? 'true' : null,
                   'aria-describedby' => $describedBy ?: null,
               ], [
                   'type', 'id', 'name', 'value', 'required', 'disabled', 'readonly',
                   'aria-readonly', 'aria-invalid', 'aria-describedby',
                   'data-state-bind', 'data-linker-bind',
               ]) !!}
               data-component="color-picker" data-color-control>

        <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-color-value
               @disabled($disabled)
               @if($stateBinding !== null) data-state-bind="{{ $stateBinding }}" @endif
               @if($linkerBinding !== null) data-linker-bind="{{ $linkerBinding }}" @endif>

        @if($showText)
            <input type="text" class="cg-field__control cg-color-picker__text"
                   value="{{ $value }}" inputmode="text" autocomplete="off"
                   aria-label="色碼" pattern="#[0-9A-Fa-f]{6}" maxlength="7"
                   @disabled($disabled) @readonly($readOnly) data-color-text>
        @endif
    </div>

    @if($presets !== [])
        <div class="cg-color-picker__presets" aria-label="預設色彩">
            @foreach($presets as $preset)
                <button type="button" class="cg-color-picker__preset @if(strcasecmp($preset, $value) === 0) is-selected @endif"
                        style="--cg-preset-color: {{ $preset }}" data-color-preset="{{ $preset }}"
                        aria-label="使用色彩 {{ $preset }}" @disabled($disabled || $readOnly)></button>
            @endforeach
        </div>
    @endif

    @if($helperText)
        <p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>
    @endif
    @if($error)
        <p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>
    @endif
</div>
