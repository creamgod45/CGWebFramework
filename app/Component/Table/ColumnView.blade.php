<span {!! $component->attributesHtml(['class' => [
          'cg-table-column',
          'cg-table-cell--'.$align,
          'cg-table-cell--nowrap' => ! $wrap,
      ]]) !!}
      data-component="table-column" data-column="{{ $key }}"
      {!! $component->interactionAttributes() !!}>{{ $label }}</span>
