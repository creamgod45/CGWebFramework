<footer {!! $component->attributesHtml(['class' => [
           'cg-footer', 'cg-footer--'.$variant, 'cg-footer--bordered' => $bordered,
       ]], ['data-component']) !!}
        data-component="footer" {!! $component->interactionAttributes() !!}>
    @if($hasColumns)
        <div class="cg-footer__columns">{!! $columns->toHtml() !!}</div>
    @endif
    @if($copyright !== null || $hasActions)
        <div class="cg-footer__bottom">
            @if($copyright !== null)<div class="cg-footer__copyright">{{ $copyright }}</div>@endif
            @if($hasActions)
                <div class="cg-footer__actions">{!! $actions->toHtml() !!}</div>
            @endif
        </div>
    @endif
</footer>
