@if(! $hideWhenSinglePage || $hasPages)
    <nav {!! $component->attributesHtml(
             ['class' => ['cg-pagination']],
             ['data-component', 'role', 'aria-label'],
         ) !!}
         data-component="pagination" role="navigation" aria-label="{{ $label }}"
         {!! $component->interactionAttributes() !!}>
        @if($previousUrl === null)
            <span class="cg-pagination__step is-disabled" aria-disabled="true">上一頁</span>
        @else
            <a class="cg-pagination__step" href="{{ $previousUrl }}" rel="prev"
               {!! $component->pageAttributes($previousPage) !!}>上一頁</a>
        @endif

        @if($lastPage !== null)
            <span class="cg-pagination__pages">
                @foreach($pages as $item)
                    @if(isset($item['ellipsis']))
                        <span class="cg-pagination__ellipsis" aria-hidden="true">…</span>
                    @elseif($item['page'] === $currentPage)
                        <span class="cg-pagination__page is-current" aria-current="page">{{ $item['page'] }}</span>
                    @else
                        <a class="cg-pagination__page" href="{{ $component->safePageUrl($paginator, $item['page']) }}"
                           {!! $component->pageAttributes($item['page']) !!}>{{ $item['page'] }}</a>
                    @endif
                @endforeach
            </span>
        @elseif(! $cursor)
            <span class="cg-pagination__page is-current" aria-current="page">{{ $currentPage }}</span>
        @endif

        @if($showSummary)
            <span class="cg-pagination__summary">
                @if($total !== null)
                    {{ $from ?? 0 }}–{{ $to ?? 0 }} / {{ $total }}
                @else
                    第 {{ $currentPage }} 頁
                @endif
            </span>
        @endif

        @if($nextUrl === null)
            <span class="cg-pagination__step is-disabled" aria-disabled="true">下一頁</span>
        @else
            <a class="cg-pagination__step" href="{{ $nextUrl }}" rel="next"
               {!! $component->pageAttributes($nextPage) !!}>下一頁</a>
        @endif
    </nav>
@endif
