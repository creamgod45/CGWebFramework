@php
    /**
     * 檢視頁的「body 內容」。兩個入口共用：
     *   1. pages/customer/view.blade.php          —— 正常導頁
     *   2. renderCallSafely(mode=page)            —— render-blade 的 page 模式
     *
     * page 模式會整個換掉 document.body，所以選單必須包在這裡面，
     * 否則換完之後導覽列就消失了。
     *
     * 但正常導頁時 layout 已經渲染過選單，再包一次會變成兩排。
     * 所以只有 standalone（render-blade page 模式）才自帶選單。
     */
    // 選單是可關閉的（session menu_enable）。不能讀 $menuEnable ——
    // 那是 MenuViewComposer 給 layout 的變數，片段單獨渲染時不存在。
    $standalone = $standalone ?? false;
    $withMenu = $standalone && session('menu_enable', true);
@endphp
@if($withMenu)
    @include('components.layout.menu-bar')
@endif

<div class="customer-page">
    {{-- 明細本身再由 renderBladeAuto 取一次；page 插入後 activate() 會掃到它 --}}
    <div id="customer-detail-host"
         class="customer-detail-host"
         @renderAuto(\App\Http\Controllers\CustomerController::class, 'components', ['id' => $customer->id, 'mode' => 'detail'])>
        <div class="customer-detail-skeleton" aria-hidden="true">
            <span></span><span></span><span></span>
        </div>
    </div>

    <noscript>
        <p class="customer-empty">
            @lang('customer.noscript')
            <a href="{{ route('customer.index') }}">@lang('customer.back')</a>
        </p>
    </noscript>
</div>
