@if($disabled)
    <span {!! $component->attributesHtml(['class' => [
              'cg-action', 'cg-dropdown-trigger', 'cg-action--'.$variant,
              'cg-action--'.$color, 'cg-action--'.$size, 'is-disabled',
          ]], ['data-linker-bind', 'data-state-set', 'data-state-toggle']) !!}
          data-component="dropdown-menu" aria-disabled="true">
        <span class="cg-action__label">{{ $label }}</span>
        @if($icon !== null) {!! $icon->toHtml() !!} @endif
    </span>
@else
    <details class="cg-dropdown cg-dropdown--{{ $placement }} cg-dropdown--{{ $width }}"
             data-component="dropdown-menu" @if($open) open @endif>
        <summary {!! $component->attributesHtml(['class' => [
                     'cg-action', 'cg-dropdown-trigger', 'cg-action--'.$variant,
                     'cg-action--'.$color, 'cg-action--'.$size,
                 ]]) !!}
                 {!! $component->interactionAttributes() !!}>
            @if($icon !== null && $iconPosition === 'before') {!! $icon->toHtml() !!} @endif
            <span class="cg-action__label">{{ $label }}</span>
            @if($icon !== null && $iconPosition === 'after') {!! $icon->toHtml() !!} @endif
        </summary>

        <div class="cg-dropdown__panel">
            @foreach($actions as $action)
                <div class="cg-dropdown__item">{!! $action->toHtml() !!}</div>
            @endforeach
        </div>
    </details>
@endif
