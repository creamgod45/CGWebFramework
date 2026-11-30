@php
    $classes = [
        'cg-item-list', 'cg-item-list--'.$spacing,
        'cg-item-list--ordered' => $ordered,
        'cg-item-list--divided' => $divided,
    ];
@endphp
@if($ordered)
    <ol {!! $component->attributesHtml(['class' => $classes], ['data-component', 'aria-label', 'start']) !!}
        data-component="item-list" @if($label !== null) aria-label="{{ $label }}" @endif
        @if($start !== 1) start="{{ $start }}" @endif {!! $component->interactionAttributes() !!}>
@else
    <ul {!! $component->attributesHtml(['class' => $classes], ['data-component', 'aria-label']) !!}
        data-component="item-list" @if($label !== null) aria-label="{{ $label }}" @endif
        {!! $component->interactionAttributes() !!}>
@endif
    @foreach($items as $item)
        @include('cg-component::ItemList.ListItemRow', ['item' => $item])
    @endforeach
@if($ordered)</ol>@else</ul>@endif
