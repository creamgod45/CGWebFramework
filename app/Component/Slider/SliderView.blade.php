<div class="cg-field @if($error) has-error @endif" data-field="{{ $name }}" data-slider>
    <div class="cg-slider__heading">
        @if($labelComponent !== null)
            {!! $labelComponent->toHtml() !!}
        @endif
        @if($showValue)
            <output class="cg-slider__output" for="{{ $id }}" data-slider-output
                    data-prefix="{{ $prefix }}" data-suffix="{{ $suffix }}">{{ $prefix }}{{ $value }}{{ $suffix }}</output>
        @endif
    </div>

    <input {!! $component->attributesHtml([
               'class' => ['cg-slider'],
               'type' => 'range',
               'id' => $id,
               'name' => $name,
               'min' => $min,
               'max' => $max,
               'step' => $step,
               'value' => $value,
               'required' => $required,
               'disabled' => $disabled,
               'aria-readonly' => $readOnly ? 'true' : null,
               'aria-valuetext' => $prefix.$value.$suffix,
               'aria-invalid' => $error ? 'true' : null,
               'aria-describedby' => $describedBy ?: null,
               'style' => '--cg-slider-progress: '.$progress.'%',
           ], [
               'type', 'id', 'name', 'min', 'max', 'step', 'value', 'required', 'disabled', 'readonly',
               'aria-readonly', 'aria-valuetext', 'aria-invalid', 'aria-describedby', 'style',
           ]) !!}
           data-component="slider" data-slider-prefix="{{ $prefix }}" data-slider-suffix="{{ $suffix }}"
           @if($readOnly) data-slider-readonly @endif
           {!! $component->interactionAttributes() !!}>

    @if($helperText)
        <p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>
    @endif
    @if($error)
        <p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>
    @endif
</div>
