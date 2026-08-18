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

<div class="customer-page">

    {{--
        表單由伺服器渲染，交換時走 render-blade。
        首次載入直接 @include，所以沒有 JS 也能新增；
        customerEdit / customerReset 只是把這個容器的內容換掉。
    --}}
    <div id="customer-form-host" data-render-name="{{ \App\Http\Controllers\CustomerController::class }}">
        @include('partials.customer.form')
    </div>

    <section class="customer-list">
        <h2 class="customer-list-title">
            @lang('customer.list', ['count' => $customers->total()])
        </h2>

        @forelse($customers as $customer)
            <article class="customer-card" data-customer-row="{{ $customer->id }}">
                <div class="customer-card-avatar">
                    @if($customer->avatarUrl())
                        <img src="{{ $customer->avatarUrl() }}" alt="{{ $customer->name }}">
                    @else
                        <span>{{ Str::upper(Str::substr($customer->name, 0, 1)) }}</span>
                    @endif
                </div>

                <div class="customer-card-body">
                    <p class="customer-card-name">{{ $customer->name }}</p>
                    <p class="customer-card-meta">{{ $customer->email }}</p>
                    @if($customer->phone)
                        <p class="customer-card-meta">{{ $customer->phone }}</p>
                    @endif
                    @if($customer->city || $customer->state || $customer->country)
                        <p class="customer-card-meta">
                            {{ collect([$customer->city, $customer->state, $customer->country])->filter()->implode(', ') }}
                        </p>
                    @endif
                </div>

                <div class="customer-card-actions">
                    {{-- 保留 href：中鍵開新分頁、無 JS 時都走正常導頁 --}}
                    <a class="form-input-button fit"
                       href="{{ route('customer.view', $customer) }}"
                       @cgEvent('customerView', [
                           'render-name' => \App\Http\Controllers\CustomerController::class,
                           'params' => ['id' => $customer->id],
                       ])>
                        @lang('customer.view')
                    </a>

                    {{-- 只傳 id；表單內容由伺服器渲染，DOM 裡不再攤開整筆資料 --}}
                    <button type="button"
                            class="form-input-button fit"
                            @cgEvent('customerEdit', ['params' => ['id' => $customer->id]])>
                        @lang('customer.edit')
                    </button>

                    <button type="button"
                            class="form-input-button fit"
                            @cgEvent('customerDelete', [
                                'name' => $customer->name,
                                'notify-target' => '#customer-form-host',
                                'url' => route('customer.delete', $customer),
                            ])>
                        @lang('customer.delete')
                    </button>
                </div>
            </article>
        @empty
            <p class="customer-empty">@lang('customer.empty')</p>
        @endforelse

        {{ $customers->links() }}
    </section>
</div>
