<div class="cg-field @if($error) has-error @endif" data-field="{{ $name }}">
    @if($labelComponent !== null)
        {!! $labelComponent->toHtml() !!}
    @endif

    <div class="cg-combobox" data-combobox @if($readOnly) data-combobox-readonly="true" @endif>
        <div class="cg-combobox__control-wrap">
            <input {!! $component->attributesHtml([
                       'class' => ['cg-field__control', 'cg-combobox__control'],
                       'type' => 'text',
                       'id' => $id,
                       'value' => $selectedLabel,
                       'placeholder' => $placeholder,
                       'autocomplete' => $autocomplete,
                       'required' => $required,
                       'disabled' => $disabled,
                       'readonly' => $readOnly,
                       'role' => 'combobox',
                       'aria-autocomplete' => 'list',
                       'aria-haspopup' => 'listbox',
                       'aria-expanded' => 'false',
                       'aria-controls' => $listboxId,
                       'aria-invalid' => $error ? 'true' : null,
                       'aria-describedby' => $describedBy ?: null,
                   ], [
                       'type', 'id', 'name', 'value', 'required', 'disabled', 'readonly', 'role',
                       'aria-autocomplete', 'aria-haspopup', 'aria-expanded', 'aria-controls',
                       'aria-activedescendant', 'aria-invalid', 'aria-describedby',
                       'data-state-bind', 'data-linker-bind',
                   ]) !!}
                   data-component="combobox" data-combobox-input>

            @if($clearable && ! $disabled && ! $readOnly)
                <button type="button" class="cg-combobox__clear" data-combobox-clear
                        aria-label="{{ $clearLabel }}" @if($selectedValue === '') hidden @endif>×</button>
            @endif
            <span class="cg-combobox__indicator" aria-hidden="true">⌄</span>
        </div>

        <input type="hidden" name="{{ $name }}" value="{{ $selectedValue }}" data-combobox-value
               @disabled($disabled)
               @if($stateBinding !== null) data-state-bind="{{ $stateBinding }}" @endif
               @if($linkerBinding !== null) data-linker-bind="{{ $linkerBinding }}" @endif
               {!! $component->interactionAttributes() !!}>

        <div class="cg-combobox__listbox" id="{{ $listboxId }}" role="listbox"
             data-combobox-listbox hidden>
            @foreach($options as $option)
                @php($optionId = $listboxId.'-'.substr(hash('xxh128', $option['value']), 0, 12))
                <div {!! $option['component']->attributesHtml(['class' => [
                          'cg-combobox__option',
                          'is-selected' => $option['value'] === $selectedValue,
                      ]], ['id', 'role', 'aria-selected', 'aria-disabled']) !!}
                     id="{{ $optionId }}" role="option"
                     aria-selected="{{ $option['value'] === $selectedValue ? 'true' : 'false' }}"
                     @if($option['disabled']) aria-disabled="true" @endif
                     data-combobox-value="{{ $option['value'] }}"
                     data-combobox-label="{{ $option['label'] }}"
                     data-combobox-search="{{ implode(' ', array_merge([$option['label'], $option['description'] ?? ''], $option['keywords'])) }}">
                    <span class="cg-combobox__option-label">{{ $option['label'] }}</span>
                    @if($option['description'] !== null)
                        <span class="cg-combobox__option-description">{{ $option['description'] }}</span>
                    @endif
                </div>
            @endforeach
            <div class="cg-combobox__empty" data-combobox-empty hidden>{{ $emptyMessage }}</div>
        </div>
    </div>

    @if($helperText)
        <p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>
    @endif
    @if($error)
        <p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>
    @endif
</div>
