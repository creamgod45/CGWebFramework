<span {!! $component->attributesHtml(['class' => ['cg-table-column-group', 'cg-table-cell--'.$align]]) !!}
      data-component="table-column-group" data-column-group="{{ $key }}"
      {!! $component->interactionAttributes() !!}>{{ $label }}</span>
