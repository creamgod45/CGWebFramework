@php
    $classes = ['cg-step', 'cg-step__content', 'cg-step--'.$status, 'is-disabled' => $disabled];
@endphp
@if($url !== null && ! $disabled)
    <a {!! $component->attributesHtml(['class' => $classes], ['data-component', 'data-step', 'data-status']) !!}
       data-component="step" data-step="{{ $component->key() }}" data-status="{{ $status }}" href="{{ $url }}"
       @if(in_array($status, ['current', 'error'], true)) aria-current="step" @endif
       {!! $component->interactionAttributes() !!}>
@else
    <span {!! $component->attributesHtml(['class' => $classes], ['data-component', 'data-step', 'data-status']) !!}
          data-component="step" data-step="{{ $component->key() }}" data-status="{{ $status }}"
          @if(in_array($status, ['current', 'error'], true)) aria-current="step" @endif
          @if($disabled) aria-disabled="true" @endif
          @if(! $disabled) {!! $component->interactionAttributes() !!} @endif>
@endif
    <span class="cg-step__marker">@if($icon !== null){!! $icon->toHtml() !!}@else{{ $component->key() }}@endif</span>
    <span class="cg-step__text"><span class="cg-step__label">{{ $label }}</span>
        @if($description !== null)<span class="cg-step__description">{{ $description }}</span>@endif
    </span>
@if($url !== null && ! $disabled)</a>@else</span>@endif
