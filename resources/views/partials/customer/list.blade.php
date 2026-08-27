@php
    /**
     * 客戶列表的 body 內容。兩個入口共用：
     *   1. pages/customer/index.blade.php   —— 正常導頁
     *   2. renderCallSafely(mode=list)      —— render-blade 的 page 模式
     *
     * $customers 由 CustomerViewComposer 提供（AppServiceProvider 兩個 view 都有註冊）。
     */
    // 選單是可關閉的（session menu_enable）。不能讀 $menuEnable ——
    // 那是 MenuViewComposer 給 layout 的變數，片段單獨渲染時不存在。
    $standalone = $standalone ?? false;
    $withMenu = $standalone && session('menu_enable', true);
@endphp
@if($withMenu)
    @include('components.layout.menu-bar')
@endif

{{--
    @linker 會掛載一個 CustomerLinker 實例並輸出 data-linker / data-linker-instance。
    實例狀態（正在編輯哪一筆、目前關鍵字）住在伺服器，前端只拿到一個 uuid ——
    看不到也改不到，所以「正在編輯的 id」對伺服器來說是可信的。
--}}
<div class="customer-page" @linker('customer')>

    {{--
        表單由伺服器渲染，交換時走 render-blade。
        首次載入直接 @include，所以沒有 JS 也能新增；
        customerEdit / customerReset 只是把這個容器的內容換掉。
    --}}
    <div id="customer-form-host" data-render-name="{{ \App\Http\Controllers\CustomerController::class }}">
        @include('partials.customer.form')
    </div>

    {{--
        搜尋列。整個互動只有屬性，沒有模組 JS：
        送出 → CustomerLinker::search() → 伺服器回 data + 一個 render.fragment 動作
    --}}
    <section class="customer-filters" @renderObject('customerList', ['render', 'state:read', 'state:write'])>
        <label>
            @lang('customer.search')
            <input type="search"
                   data-state-bind="keyword"
                   data-linker-call="search"
                   data-linker-on="input"
                   data-linker-debounce="400"
                   data-linker-args="keyword"
                   placeholder="@lang('customer.search_hint')">
        </label>

        <p class="customer-filter-hint" data-state-show="hasKeyword">
            @lang('customer.search_result', ['count' => ''])<span data-state-text="matchCount">0</span>
        </p>
    </section>

    {{-- 重新渲染的注入點。只有這一塊會被換掉 --}}
    <div id="customer-list-results">
        @include('partials.customer.results')
    </div>
</div>
