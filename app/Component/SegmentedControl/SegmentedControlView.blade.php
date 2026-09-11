<fieldset class="cg-field cg-segmented-control @if($block) cg-segmented-control--block @endif @if($error) has-error @endif"
          data-field="{{ $name }}" data-component="segmented-control"
          @disabled($disabled) @if($describedBy) aria-describedby="{{ $describedBy }}" @endif>
    <legend class="cg-segmented-control__legend">
        @if($label instanceof \Illuminate\Contracts\Support\Htmlable)
            {!! $label->toHtml() !!}
        @else
            {{ $label ?? $name }}
        @endif
        @if($required)<span aria-hidden="true"> *</span>@endif
    </legend>

    <div class="cg-segmented-control__group cg-segmented-control__group--{{ $size }}">
        @foreach($options as $index => $option)
            @php($optionId = $id.'-'.$index)
            <div class="cg-segmented-control__option">
                <input {!! $component->attributesHtml([
                           'class' => ['cg-segmented-control__input'],
                           'type' => 'radio',
                           'id' => $optionId,
                           'name' => $name,
                           'value' => $option['value'],
                           'checked' => $selectedValue === $option['value'],
                           'required' => $required,
                           'disabled' => $disabled || $option['disabled'],
                           'aria-invalid' => $error ? 'true' : null,
                       ], ['type', 'id', 'name', 'value', 'checked', 'required', 'disabled', 'readonly', 'aria-invalid']) !!}
                       data-segmented-option
                       {!! $component->interactionAttributes() !!}>
                <label for="{{ $optionId }}" class="cg-segmented-control__label">
                    @if($option['label'] instanceof \Illuminate\Contracts\Support\Htmlable)
                        {!! $option['label']->toHtml() !!}
                    @else
                        {{ $option['label'] }}
                    @endif
                </label>
            </div>
        @endforeach
    </div>

    @if($helperText)
        <p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>
    @endif
    @if($error)
        <p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>
    @endif
</fieldset>
