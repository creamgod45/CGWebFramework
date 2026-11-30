<aside {!! $component->attributesHtml(['class' => [
           'cg-feedback', 'cg-callout', 'cg-feedback--'.$type,
       ]], ['data-component', 'role', 'aria-live', 'aria-atomic', 'data-state-show']) !!}
       data-component="callout" role="{{ $role }}" aria-live="{{ $live }}" aria-atomic="true"
       @if($dismissible) data-state-show="{{ $visibilityStateKey }}" @endif
       {!! $component->interactionAttributes() !!}>
    @if($icon !== null)<span class="cg-feedback__icon">{!! $icon->toHtml() !!}</span>@endif
    <div class="cg-feedback__body">
        @if($title !== null && $title !== '')<p class="cg-feedback__title">{{ $title }}</p>@endif
        <div class="cg-feedback__message">{{ $message }}</div>
        @if(! $actions->getComponents()->isEmpty())
            <div class="cg-feedback__actions">{!! $actions->toHtml() !!}</div>
        @endif
    </div>
    @if($dismissible)
        <button type="button" class="cg-feedback__close"
                data-state-set="{{ $visibilityStateKey }}=false" aria-label="{{ $closeLabel }}">×</button>
    @endif
</aside>
