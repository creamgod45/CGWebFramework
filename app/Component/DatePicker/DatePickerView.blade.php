<div class="cg-field @if($error) has-error @endif" data-field="{{ $name }}" data-date-picker
     data-date-picker-format="{{ $displayFormat }}" data-date-picker-week-start="{{ $weekStartsOn }}"
     data-date-picker-month="{{ $initialMonth }}" data-date-picker-readonly="{{ $readOnly ? 'true' : 'false' }}"
     data-date-picker-placeholder="{{ $placeholder }}"
     {!! $component->interactionAttributes() !!}>
    @if($labelComponent !== null){!! $labelComponent->toHtml() !!}@endif

    <div class="cg-date-picker__control-wrap">
        <input {!! $component->attributesHtml([
                   'class' => ['cg-field__control', 'cg-date-picker__native'],
                   'type' => 'date',
                   'id' => $id,
                   'name' => $name,
                   'value' => $value,
                   'min' => $min,
                   'max' => $max,
                   'required' => $required,
                   'disabled' => $disabled,
                   'readonly' => $readOnly,
                   'aria-invalid' => $error ? 'true' : null,
                   'aria-describedby' => $describedBy ?: null,
               ], ['type', 'id', 'name', 'value', 'min', 'max', 'required', 'disabled', 'readonly', 'aria-invalid', 'aria-describedby']) !!}
               data-component="date-picker" data-date-picker-value>
        <button type="button" class="cg-field__control cg-date-picker__trigger" id="{{ $id }}-trigger"
                data-date-picker-trigger aria-haspopup="dialog" aria-expanded="false"
                aria-controls="{{ $id }}-calendar" @disabled($disabled || $readOnly) hidden>
            <span data-date-picker-display>{{ $displayValue ?? $placeholder }}</span>
            <span aria-hidden="true">▾</span>
        </button>
    </div>

    <div class="cg-date-picker__calendar" id="{{ $id }}-calendar" data-date-picker-calendar
         role="dialog" aria-modal="false" aria-label="選擇日期" hidden>
        <div class="cg-date-picker__header">
            <button type="button" data-date-picker-previous aria-label="上一個月">‹</button>
            <strong data-date-picker-month-label aria-live="polite"></strong>
            <button type="button" data-date-picker-next aria-label="下一個月">›</button>
        </div>
        <div class="cg-date-picker__grid" data-date-picker-grid role="grid"></div>
        @if($clearable)
            <button type="button" class="cg-date-picker__clear" data-date-picker-clear
                    @disabled($disabled || $readOnly)>清除日期</button>
        @endif
    </div>

    @if($helperText)<p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>@endif
    @if($error)<p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>@endif
</div>
