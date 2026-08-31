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
    兩個邊界掛在同一個 div 上，但管的事情不同：

      @linker        —— 伺服器端實例（正在編輯誰、目前關鍵字住在 cache）
      @renderObject  —— 客戶端狀態的命名空間與允許清單

    @renderObject 要包住**整個**頁面，不能只包搜尋列：linker 回來的 data
    要寫進客戶端狀態，而寫入者是「觸發呼叫的那個元素」—— 清單裡的編輯 /
    刪除鈕、表單裡的送出鈕都會寫，它們都得在物件裡面。
    只包搜尋列的話，那些按鈕會拿到「不在任何 data-render-blade-object 裡面」。
--}}
<div class="customer-page"
     @linker('customer')
     @renderObject('customerList', ['render', 'state:read', 'state:write'])>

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
    <section class="customer-filters">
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
