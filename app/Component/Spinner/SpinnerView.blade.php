<span {!! $component->attributesHtml(['class' => [
          'cg-spinner', 'cg-spinner--'.$color, 'cg-spinner--'.$size,
      ]], ['data-component', 'role', 'aria-label', 'aria-hidden']) !!}
      data-component="spinner"
      @if($decorative) aria-hidden="true" @else role="status" aria-label="{{ $label }}" @endif
      {!! $component->interactionAttributes() !!}>
    <svg viewBox="0 0 24 24" aria-hidden="true">
        <circle class="cg-spinner__track" cx="12" cy="12" r="9" fill="none" stroke-width="3"></circle>
        <path class="cg-spinner__arc" d="M12 3a9 9 0 0 1 9 9" fill="none" stroke-width="3" stroke-linecap="round"></path>
    </svg>
</span>
