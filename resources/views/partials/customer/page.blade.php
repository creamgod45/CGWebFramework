@php
    use App\Http\Controllers\CustomerController;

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
    {{--
        明細在伺服器端就地渲染。

        原本是 @renderAuto：瀏覽器收到佔位符之後再發第二趟請求拿內容。
        但 controller 與 params 在渲染這一層就已經知道了，那趟 RTT 是白付的
        —— 量測過，兩趟 gzip 後合計約 1.3KB，省的不是位元組而是往返。

        骨架動畫跟著移除：內容一開始就在，沒有載入狀態可顯示。
        真正需要延遲載入的情境（很重、而且不一定會被看到）才用 @renderAuto。
    --}}
    <div id="customer-detail-host" class="customer-detail-host">
        @renderInline(CustomerController::class, ['id' => $customer->id, 'mode' => 'detail'])
    </div>

    <noscript>
        <p class="customer-empty">
            @lang('customer.noscript')
            <a href="{{ route('customer.index') }}">@lang('customer.back')</a>
        </p>
    </noscript>
</div>
