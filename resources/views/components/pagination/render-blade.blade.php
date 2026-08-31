{{--
    分頁器的模板。取代 Laravel 內建的那份（Tailwind 預設樣式 + 純 <a href>）。

    這裡解決兩件事：

    1. **href 的基準網址。**
       paginator 的連結是「當前請求的網址 + ?page=N」。片段被 render-blade
       重畫時，當前請求是 POST /render-blade —— 連結會變成
       /render-blade?page=2，點下去是 GET /render-blade → 405。
       所以基準改成 MenuContext::url()：一般導頁是當前網址，走 render-blade
       時是前端送來的目標頁。這是模板的事，不該讓 controller 去改全域 resolver。

    2. **點擊行為接管。**
       有帶 render 參數時，連結會多出 data-cg-event="renderBlade" 與
       data-param-page，點下去只換清單那一塊，不整頁重載。
       href 保留真實網址 —— 中鍵開新分頁、沒有 JS 時照樣能用。

    用法：

        {{ $issues->links('components.pagination.render-blade', [
            'render' => \App\Http\Controllers\IssueController::class,
            'params' => ['mode' => 'results'],
            'target' => '#issue-results',
        ]) }}

    沒有 render 參數時就只是「換了樣式的一般分頁」，一樣可以用。

    注意：要接管點擊，這段必須落在允許 render 的 @renderObject 裡面，
    否則 renderBlade 會拒絕（console 會說原因），連結退回一般導頁。
--}}

@php
    /*
     * withPath() 是**逐個實例**的，不動全域 resolver ——
     * 同一頁有兩個分頁清單也不會互相影響。
     *
     * 篩選條件跟著 query 走：render-blade 路徑由 controller 的
     * bridgeFilters() 搬進 query bag，所以兩條路徑在這裡是一樣的。
     */
    $paginator = $paginator->withPath(\App\Support\MenuContext::url());
    $keep = \Illuminate\Support\Arr::except(request()->query(), ['page']);
    $paginator = $paginator->appends(array_filter($keep, fn ($value) => $value !== '' && $value !== null));

    $renderName = $render ?? null;
    $renderTarget = $target ?? null;
    $renderParams = $params ?? [];
    $renderMethod = $method ?? 'components';

    // 接管需要兩個條件同時成立：知道要問誰、知道要塞哪裡
    $takeover = $renderName !== null && $renderTarget !== null;

    // page 放後面：呼叫端傳的 params 不該蓋掉「要去第幾頁」
    $renderFor = fn (int $page) => array_merge($renderParams, ['page' => $page]);
@endphp

@if($paginator->hasPages())
    <nav class="cg-pager" role="navigation" aria-label="@lang('pagination.label')">
        @if($paginator->onFirstPage())
            <span class="cg-pager-step is-disabled" aria-disabled="true">@lang('pagination.previous')</span>
        @else
            <a class="cg-pager-step"
               href="{{ $paginator->previousPageUrl() }}"
               rel="prev"
               @if($takeover)@renderBlade($renderName, $renderMethod, $renderFor($paginator->currentPage() - 1), $renderTarget)@endif>@lang('pagination.previous')</a>
        @endif

        <span class="cg-pager-pages">
            @foreach($paginator->getUrlRange(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)) as $page => $url)
                @if($page === $paginator->currentPage())
                    <span class="cg-pager-page is-current" aria-current="page">{{ $page }}</span>
                @else
                    <a class="cg-pager-page"
                       href="{{ $url }}"
                       @if($takeover)@renderBlade($renderName, $renderMethod, $renderFor($page), $renderTarget)@endif>{{ $page }}</a>
                @endif
            @endforeach
        </span>

        <span class="cg-pager-count">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}（{{ $paginator->total() }}）</span>

        @if($paginator->hasMorePages())
            <a class="cg-pager-step"
               href="{{ $paginator->nextPageUrl() }}"
               rel="next"
               @if($takeover)@renderBlade($renderName, $renderMethod, $renderFor($paginator->currentPage() + 1), $renderTarget)@endif>@lang('pagination.next')</a>
        @else
            <span class="cg-pager-step is-disabled" aria-disabled="true">@lang('pagination.next')</span>
        @endif
    </nav>
@endif
