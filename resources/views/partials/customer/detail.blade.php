@php
    /**
     * 客戶明細。兩個入口共用：
     *   1. pages/customer/view.blade.php          —— 獨立頁面，可直接連結、無 JS 也能看
     *   2. CustomerController::renderCallSafely() —— render-blade 以 mode=detail 取得
     */
    $fields = ['email', 'phone', 'address', 'city', 'state', 'country', 'zip_code'];
@endphp
{{--
    明細頁自己掛一個 linker 實例與物件邊界。

    列表頁的 @linker 在 .customer-page 上，但明細有兩個入口（獨立頁面、
    render-blade 的 detail 片段），不保證外面有人掛過 —— 掛在這裡最穩，
    代價是每次渲染明細會多開一個實例（TTL 30 分鐘後自己過期）。
--}}
<article class="customer-detail"
         @linker('customer')
         @renderObject('customerDetail', ['render', 'state:read', 'state:write'])>
    <header class="customer-detail-head">
        <div class="customer-detail-avatar">
            @if($customer->avatarUrl())
                <img src="{{ $customer->avatarUrl() }}" alt="{{ $customer->name }}">
            @else
                <span>{{ Str::upper(Str::substr($customer->name, 0, 1)) }}</span>
            @endif
        </div>

        <div class="customer-detail-heading">
            <h1 class="customer-detail-name">{{ $customer->name }}</h1>
            <p class="customer-detail-sub">
                @lang('customer.created_at', ['date' => $customer->created_at?->format('Y-m-d H:i')])
            </p>
        </div>
    </header>

    <dl class="customer-detail-fields">
        @foreach($fields as $field)
            <div class="customer-detail-row">
                <dt>@lang('view.components.'.$field)</dt>
                {{-- 空值顯示破折號，不要留空白讓人以為版面壞了 --}}
                <dd @class(['is-empty' => blank($customer->{$field})])>
                    {{ filled($customer->{$field}) ? $customer->{$field} : '—' }}
                </dd>
            </div>
        @endforeach
    </dl>

    <footer class="customer-detail-actions">
        {{-- 保留 href：中鍵開新分頁、無 JS 時都走正常導頁 --}}
        <a class="form-input-button fit"
           href="{{ route('customer.index') }}"
           @cgEvent('customerIndex', ['render-name' => \App\Http\Controllers\CustomerController::class])>
            @lang('customer.back')
        </a>

        {{-- back=1：這一頁沒有列表可以重畫，刪完由伺服器決定換回列表頁 --}}
        <button type="button"
                class="form-input-button fit"
                data-linker-call="remove"
                data-linker-args='{"id": {{ $customer->id }}, "back": true}'
                data-linker-confirm="{{ __('customer.confirm_delete', ['name' => $customer->name]) }}"
                data-linker-confirm-danger
                data-linker-confirm-title="{{ __('customer.delete') }}"
                data-linker-confirm-label="{{ __('customer.delete') }}"
                data-linker-confirm-target=".customer-detail-actions">
            @lang('customer.delete')
        </button>
    </footer>
</article>
