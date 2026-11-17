<fieldset {!! $component->attributesHtml([
              'class' => ['cg-field', 'cg-rating-field', 'has-error' => (bool) $error],
          ], [
              'data-component', 'id', 'name', 'value', 'required', 'disabled', 'readonly', 'role',
              'aria-invalid', 'aria-describedby', 'data-state-bind', 'data-linker-bind',
          ]) !!}
          data-component="rating" data-field="{{ $name }}" data-rating data-rating-max="{{ $maxRating }}"
          @if($readOnly) aria-readonly="true" @endif @disabled($disabled)
          {!! $component->interactionAttributes() !!}>
    @if($label !== null)
        <legend class="cg-field__label">
            {{ $label }}
            @if($required)<span class="cg-field__required" aria-hidden="true">*</span>@endif
        </legend>
    @endif

    @if($readOnly)
        <input type="hidden" name="{{ $name }}" value="{{ $value ?? '' }}"
               data-rating-value @disabled($disabled)>
    @endif

    <div class="cg-rating__row">
        <span class="cg-rating__stars">
            @for($rating = 1; $rating <= $maxRating; $rating++)
                <input class="cg-rating__input" type="radio" id="{{ $id }}-{{ $rating }}"
                       name="{{ $name }}" value="{{ $rating }}"
                       @checked($value === $rating) @required($required) @disabled($disabled || $readOnly)
                       aria-label="{{ $rating }} / {{ $maxRating }}"
                       @if($error) aria-invalid="true" @endif
                       @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                       @if($stateBinding !== null) data-state-bind="{{ $stateBinding }}" @endif
                       @if($linkerBinding !== null) data-linker-bind="{{ $linkerBinding }}" @endif
                       data-rating-input>
                <label class="cg-rating__star @if($value !== null && $rating <= $value) is-filled @endif"
                       for="{{ $id }}-{{ $rating }}" aria-hidden="true" data-rating-star="{{ $rating }}">★</label>
            @endfor
        </span>

        @if($showValue)
            <output class="cg-rating__output" data-rating-output>{{ $value ?? 0 }} / {{ $maxRating }}</output>
        @endif

        @if($clearable && ! $disabled && ! $readOnly)
            <button type="button" class="cg-rating__clear" data-rating-clear
                    aria-label="{{ $clearLabel }}" @if($value === null) hidden @endif>×</button>
        @endif
    </div>

    @if($helperText)
        <p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>
    @endif
    @if($error)
        <p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>
    @endif
</fieldset>
