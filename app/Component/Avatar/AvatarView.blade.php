<span {!! $component->attributesHtml(['class' => [
          'cg-avatar', 'cg-avatar--'.$shape, 'cg-avatar--'.$size,
      ]], ['data-component', 'data-status', 'role', 'aria-label', 'aria-hidden']) !!}
      data-component="avatar" @if($status !== null) data-status="{{ $status }}" @endif
      @if($decorative) aria-hidden="true" @endif
      {!! $component->interactionAttributes() !!}>
    @if($source !== null)
        <img class="cg-avatar__image" src="{{ $source }}" alt="{{ $decorative ? '' : $name }}"
             loading="{{ $loading }}" decoding="async">
    @else
        <span class="cg-avatar__initials" @if($decorative) aria-hidden="true" @else role="img" aria-label="{{ $name }}" @endif>{{ $initials }}</span>
    @endif
    @if($status !== null)
        <span class="cg-avatar__status cg-avatar__status--{{ $status }}" aria-hidden="true"></span>
        @unless($decorative)<span class="cg-visually-hidden">{{ __('Status: :status', ['status' => $status]) }}</span>@endunless
    @endif
</span>
