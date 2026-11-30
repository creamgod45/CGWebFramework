<div {!! $component->attributesHtml(['class' => [
         'cg-note', 'cg-note--toast', 'cg-note--'.$type,
     ]], ['data-component', 'data-notify-static', 'data-notify-id', 'data-notify-kind',
           'data-notify-timeout', 'data-notify-delay', 'role', 'aria-live', 'aria-atomic']) !!}
     data-component="toast" data-notify-static data-notify-id="{{ $toastId }}"
     data-notify-kind="toast" data-notify-timeout="{{ $timeout }}" data-notify-delay="{{ $delay }}"
     role="{{ $role }}" aria-live="{{ $live }}" aria-atomic="true"
     {!! $component->interactionAttributes() !!}>
    @if($icon !== null)<span class="cg-note-icon">{!! $icon->toHtml() !!}</span>@endif
    <div class="cg-note-body">
        @if($title !== null && $title !== '')<p class="cg-note-title">{{ $title }}</p>@endif
        <div class="cg-note-message">{{ $message }}</div>
        @if(! $actions->getComponents()->isEmpty())
            <div class="cg-note-actions">{!! $actions->toHtml() !!}</div>
        @endif
    </div>
    @if($dismissible)
        <button type="button" class="cg-note-close" data-notify-action="dismiss"
                aria-label="{{ $closeLabel }}">×</button>
    @endif
</div>
