<details {!! $component->attributesHtml(
             ['class' => ['cg-accordion__item']],
             ['open', 'data-component'],
         ) !!}
         data-component="accordion-item" @if($open) open @endif
         {!! $component->interactionAttributes() !!}>
    <summary class="cg-accordion__summary" id="{{ $domId }}-summary"
             aria-controls="{{ $domId }}-content">
        <span class="cg-accordion__label">
            @if($icon !== null){!! $icon->toHtml() !!}@endif
            <span>{{ $label }}</span>
        </span>
        <span class="cg-accordion__indicator" aria-hidden="true">⌄</span>
    </summary>
    <div class="cg-accordion__content" id="{{ $domId }}-content"
         role="region" aria-labelledby="{{ $domId }}-summary">
        {!! $content->toHtml() !!}
    </div>
</details>
