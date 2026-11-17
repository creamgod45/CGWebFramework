<div class="cg-field @if($error) has-error @endif" data-field="{{ $name }}" data-rich-text-editor
     data-rich-text-readonly="{{ $readOnly ? 'true' : 'false' }}"
     data-rich-text-server-invalid="{{ $error ? 'true' : 'false' }}"
     @if($maxLength !== null) data-rich-text-maxlength="{{ $maxLength }}" @endif
     {!! $component->interactionAttributes() !!}>
    @if($labelComponent !== null){!! $labelComponent->toHtml() !!}@endif

    <div class="cg-rich-text-editor cg-rich-text-editor--{{ $height }}">
        @if($tools !== [] && ! $disabled && ! $readOnly)
            <div class="cg-rich-text-editor__toolbar" role="toolbar" aria-label="文字格式">
                @foreach($tools as $tool)
                    <button type="button" class="cg-rich-text-editor__tool" data-rich-text-command="{{ $tool['name'] }}"
                            aria-label="{{ $tool['label'] }}" title="{{ $tool['label'] }}">{{ $tool['label'] }}</button>
                @endforeach
            </div>
        @endif

        <div {!! $component->attributesHtml([
                  'class' => ['cg-rich-text-editor__content'],
                  'id' => $id,
                  'role' => 'textbox',
                  'contenteditable' => ! $disabled && ! $readOnly ? 'true' : 'false',
                  'tabindex' => $disabled ? '-1' : '0',
                  'aria-multiline' => 'true',
                  'aria-required' => $required ? 'true' : null,
                  'aria-readonly' => $readOnly ? 'true' : null,
                  'aria-disabled' => $disabled ? 'true' : null,
                  'aria-invalid' => $error ? 'true' : null,
                  'aria-describedby' => $describedBy ?: null,
                  'data-placeholder' => $placeholder,
              ], [
                  'id', 'role', 'contenteditable', 'tabindex', 'aria-multiline', 'aria-required',
                  'aria-readonly', 'aria-disabled', 'aria-invalid', 'aria-describedby',
                  'data-state-bind', 'data-linker-bind',
              ]) !!} data-component="rich-text-editor" data-rich-text-content>{!! $value !!}</div>

        <textarea class="cg-visually-hidden" name="{{ $name }}" tabindex="-1" aria-hidden="true"
                  data-rich-text-value @required($required) @disabled($disabled) @readonly($readOnly)
                  @if($stateBinding !== null) data-state-bind="{{ $stateBinding }}" @endif
                  @if($linkerBinding !== null) data-linker-bind="{{ $linkerBinding }}" @endif>{{ $value }}</textarea>
    </div>

    @if($maxLength !== null)<div class="cg-rich-text-editor__count" data-rich-text-count aria-live="polite"></div>@endif
    @if($helperText)<p id="{{ $helperId }}" class="cg-field__help">{{ $helperText }}</p>@endif
    @if($error)<p id="{{ $errorId }}" class="cg-field__error" role="alert">{{ $error }}</p>@endif
</div>
