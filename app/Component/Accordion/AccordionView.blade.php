<div {!! $component->attributesHtml(
         ['class' => ['cg-accordion']],
         ['data-component', 'role', 'aria-label'],
     ) !!}
     data-component="accordion" @if($label !== null) role="group" aria-label="{{ $label }}" @endif
     {!! $component->interactionAttributes() !!}>
    @foreach($items as $item)
        @php
            $itemId = $groupName.'-'.$item['key'];
        @endphp
        <details {!! $item['component']->attributesHtml(
                     ['class' => ['cg-accordion__item']],
                     ['id', 'name', 'open', 'data-accordion-item'],
                 ) !!}
                 id="{{ $itemId }}" data-accordion-item="{{ $item['key'] }}"
                 @if($single) name="{{ $groupName }}" @endif @if($item['open']) open @endif
                 {!! $item['component']->interactionAttributes() !!}>
            <summary class="cg-accordion__summary" id="{{ $itemId }}-summary"
                     aria-controls="{{ $itemId }}-content">
                <span class="cg-accordion__label">
                    @if($item['icon'] !== null){!! $item['icon']->toHtml() !!}@endif
                    <span>{{ $item['label'] }}</span>
                </span>
                <span class="cg-accordion__indicator" aria-hidden="true">⌄</span>
            </summary>
            <div class="cg-accordion__content" id="{{ $itemId }}-content"
                 role="region" aria-labelledby="{{ $itemId }}-summary">
                {!! $item['content']->toHtml() !!}
            </div>
        </details>
    @endforeach
</div>
