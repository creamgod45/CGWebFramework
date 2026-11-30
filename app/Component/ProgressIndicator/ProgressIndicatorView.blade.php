<div {!! $component->attributesHtml(['class' => [
          'cg-progress-indicator', 'cg-progress-indicator--'.$color, 'cg-progress-indicator--'.$size,
          'is-indeterminate' => $indeterminate,
      ]], ['data-component', 'role', 'aria-label', 'aria-valuemin', 'aria-valuemax', 'aria-valuenow', 'aria-valuetext']) !!}
     data-component="progress-indicator" role="progressbar" aria-label="{{ $label }}"
     aria-valuemin="{{ $min }}" aria-valuemax="{{ $max }}"
     @if(! $indeterminate) aria-valuenow="{{ $value }}" aria-valuetext="{{ $displayValue }}" @endif
     {!! $component->interactionAttributes() !!}>
    <svg class="cg-progress-indicator__svg" viewBox="0 0 36 36" aria-hidden="true">
        <circle class="cg-progress-indicator__track" cx="18" cy="18" r="15.9155" fill="none" stroke-width="3"></circle>
        <circle class="cg-progress-indicator__value" cx="18" cy="18" r="15.9155" fill="none" stroke-width="3"
                stroke-dasharray="100" @if($dashOffset !== null) stroke-dashoffset="{{ $dashOffset }}" @endif></circle>
    </svg>
    @if($showValue && $displayValue !== null)
        <span class="cg-progress-indicator__text">{{ $displayValue }}</span>
    @else
        <span class="cg-visually-hidden">{{ $label }}</span>
    @endif
</div>
