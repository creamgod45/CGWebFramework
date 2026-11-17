<section {!! $component->attributesHtml(['class' => ['cg-tab-panel']]) !!}
         data-component="tab" data-tab-key="{{ $component->key() }}"
         {!! $component->interactionAttributes() !!}>
    <header class="cg-tab-panel__heading">
        @if($icon !== null){!! $icon->toHtml() !!}@endif
        <span>{{ $label }}</span>
    </header>
    <div class="cg-tab-panel__content">{!! $content->toHtml() !!}</div>
</section>
