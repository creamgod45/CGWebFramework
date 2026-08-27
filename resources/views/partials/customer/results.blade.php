@php
    /**
     * 只有結果清單。單獨存在的理由跟 note 那邊一樣：
     * 搜尋時只換這一塊，篩選欄留在原地 —— 否則搜尋框會被換掉，
     * 值接得回來但焦點與游標位置接不回來。
     *
     * $customers 由 CustomerViewComposer 提供。
     */
@endphp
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

                    {{-- 只傳 id。伺服器記住「正在編輯誰」，之後 save 不必相信前端 --}}
                    <button type="button"
                            class="form-input-button fit"
                            data-linker-call="edit"
                            data-linker-args='{"id": {{ $customer->id }}}'>
                        @lang('customer.edit')
                    </button>

                    {{-- 二次確認由伺服器決定要不要問（回一個 ui.confirm 動作），
                         前端只是照著 pipeline 執行 --}}
                    <button type="button"
                            class="form-input-button fit"
                            data-linker-call="remove"
                            data-linker-confirm="{{ __('customer.confirm_delete', ['name' => $customer->name]) }}"
                            data-linker-args='{"id": {{ $customer->id }}}'>
                        @lang('customer.delete')
                    </button>
                </div>
            </article>
        @empty
            <p class="customer-empty">@lang('customer.empty')</p>
        @endforelse

        {{ $customers->links() }}
</section>
