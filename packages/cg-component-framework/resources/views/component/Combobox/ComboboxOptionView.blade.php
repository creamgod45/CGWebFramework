<div {!! $component->attributesHtml(['class' => ['cg-combobox__option']], ['role', 'aria-selected']) !!}
     role="option" aria-selected="false" data-combobox-value="{{ $value }}"
     @if($disabled) aria-disabled="true" @endif>
    <span class="cg-combobox__option-label">{{ $label }}</span>
    @if($description !== null)<span class="cg-combobox__option-description">{{ $description }}</span>@endif
</div>
