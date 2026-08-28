@php
    use App\Http\Controllers\TicketController;

    /**
     * 問題單列表的外殼。兩個入口共用：正常導頁與 render-blade 的 page 模式。
     * $issues / $issueFilters / 各種 options 由 IssueViewComposer 提供。
     */
    $standalone = $standalone ?? false;
    $withMenu = $standalone && session('menu_enable', true);
@endphp
@if($withMenu)
    @include('components.layout.menu-bar')
@endif

{{--
    兩個邊界掛在同一個 div 上，管的事情不同：
      @linker       —— 伺服器端實例（正在編輯哪一張、目前篩選條件）
      @renderObject —— 客戶端狀態的命名空間與允許清單

    @renderObject 要包住整頁：linker 回來的 data 是由「觸發呼叫的那個元素」
    寫進狀態的，清單裡與表單裡的按鈕都會寫。
--}}
<div class="ticket-page"
     @linker('ticket')
     @renderObject('ticketList', ['render', 'state:read', 'state:write'])
     data-state-init="{{ json_encode([
         'keyword' => $ticketFilters['keyword'] ?? '',
         'status' => $ticketFilters['status'] ?? '',
         'product' => $ticketFilters['product'] ?? '',
         'matchCount' => $tickets->total(),
     ], JSON_UNESCAPED_UNICODE) }}">

    <h1 class="ticket-title">@lang('ticket.index')</h1>

    <div id="ticket-form-host" data-render-name="{{ TicketController::class }}">
        {{-- customers 由 ticketViewComposer 提供，兩個入口共用同一個來源 --}}
        @include('partials.ticket.form', ['ticket' => null])
    </div>

    {{-- 篩選列不會被重畫，所以打字時焦點不會掉 --}}
    <section class="ticket-filters">
        <label>
            @lang('ticket.filter.keyword')
            <input type="search"
                   data-state-bind="keyword"
                   data-linker-call="filter"
                   data-linker-on="input"
                   data-linker-debounce="400"
                   data-linker-args="keyword,status,product"
                   placeholder="@lang('ticket.filter.keyword_hint')">
        </label>

        <label>
            @lang('ticket.field.status')
            <select data-state-bind="status" data-linker-call="filter" data-linker-args="keyword,status,product">
                <option value="">@lang('ticket.filter.any')</option>
                @foreach($ticketStatuses as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label>
            @lang('ticket.field.product')
            <select data-state-bind="product" data-linker-call="filter" data-linker-args="keyword,status,product">
                <option value="">@lang('ticket.filter.any')</option>
                @foreach($ticketProducts as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <p class="ticket-filter-hint">
            @lang('ticket.filter.matched')<span data-state-text="matchCount">{{ $tickets->total() }}</span>
        </p>
    </section>

    {{-- 重畫的注入點。掛載點與注入點不能是同一個元素 --}}
    <div id="ticket-list-results">
        @include('partials.ticket.results')
    </div>
</div>