<div {!! $component->attributesHtml(['class' => ['cg-progress-bar-shell']], ['data-component']) !!}
     data-component="progress-bar" {!! $component->interactionAttributes() !!}>
    @if($showLabel || $showValue)
        <div class="cg-progress__heading">
            @if($showLabel)<span class="cg-progress__label">{{ $label }}</span>@endif
            @if($showValue && $displayValue !== null)<span class="cg-progress__value">{{ $displayValue }}</span>@endif
        </div>
    @endif
    <div class="cg-progress-bar cg-progress-bar--{{ $color }} cg-progress-bar--{{ $size }} @if($indeterminate) is-indeterminate @endif"
         role="progressbar" aria-label="{{ $label }}" aria-valuemin="{{ $min }}" aria-valuemax="{{ $max }}"
         @if(! $indeterminate) aria-valuenow="{{ $value }}" aria-valuetext="{{ $displayValue }}" @endif>
        <span class="cg-progress-bar__fill" @if(! $indeterminate) style="width: {{ $percent }}%" @endif></span>
    </div>
</div>
