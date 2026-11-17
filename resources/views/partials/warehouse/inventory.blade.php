{{--
    即時庫存的資料片段：pages/warehouse/inventory 骨架載入後由 @renderAuto 取回。

    篩選列與入庫表單只在這一趟出現；之後的互動走 WarehouseLinker，
    只重畫 #warehouse-inventory-results —— 打字時焦點與 <details> 展開狀態不會掉。

    表單保留 action / method：linker 接手時 preventDefault，沒接手時照樣是一般表單。
--}}
<details class="mb-6 rounded-2xl border border-indigo-200 bg-indigo-50/60 p-5">
    <summary class="cursor-pointer font-black text-indigo-900">＋ 採購入庫／其他入庫</summary>
    <form id="warehouse-receive-form" method="post" action="{{ route('warehouse.inventory.receive') }}" class="mt-5 grid gap-4 md:grid-cols-3">
        @csrf
        <label class="text-sm font-semibold">倉庫<select name="warehouse_id" required class="mt-1 w-full rounded-xl border-slate-300"><option value="">請選擇</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}">{{ $warehouse->code }} · {{ $warehouse->name }}</option>@endforeach</select></label>
        <label class="text-sm font-semibold">品項<select name="inventory_product_id" required class="mt-1 w-full rounded-xl border-slate-300"><option value="">請選擇</option>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->sku }} · {{ $product->name }}</option>@endforeach</select></label>
        <label class="text-sm font-semibold">批號<input name="batch_number" required maxlength="48" class="mt-1 w-full rounded-xl border-slate-300" placeholder="LOT-20260911-01"></label>
        <label class="text-sm font-semibold">數量<input type="number" name="quantity" required min="1" class="mt-1 w-full rounded-xl border-slate-300"></label>
        <label class="text-sm font-semibold">有效日期（選填）<input type="date" name="expires_at" class="mt-1 w-full rounded-xl border-slate-300"></label>
        <label class="text-sm font-semibold">備註<input name="note" maxlength="500" class="mt-1 w-full rounded-xl border-slate-300" placeholder="採購單號／來源"></label>
        <div class="md:col-span-3">
            {{-- warehouse / q 是篩選列的欄位：入庫後重畫結果要沿用目前條件 --}}
            <button type="submit"
                    data-linker-call="receive"
                    data-linker-args="warehouse_id,inventory_product_id,batch_number,quantity,expires_at,note,warehouse,q"
                    class="rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">確認入庫</button>
        </div>
    </form>
</details>

<form method="get" action="{{ route('warehouse.inventory') }}" class="mb-5 flex flex-wrap gap-3 rounded-2xl border border-slate-200 bg-white p-4">
    <select name="warehouse" aria-label="倉庫"
            data-linker-call="filterInventory" data-linker-args="warehouse,q"
            class="rounded-xl border-slate-300 text-sm"><option value="">全部倉庫</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected(($filters['warehouse'] ?? null) === $warehouse->id)>{{ $warehouse->name }}</option>@endforeach</select>
    <input name="q" value="{{ $filters['q'] ?? '' }}" aria-label="搜尋 SKU 或品名"
           data-linker-call="filterInventory" data-linker-on="input" data-linker-debounce="400" data-linker-args="warehouse,q"
           class="min-w-64 rounded-xl border-slate-300 text-sm" placeholder="搜尋 SKU 或品名">
    <button type="submit" data-linker-call="filterInventory" data-linker-args="warehouse,q"
            class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white">篩選</button>
    <a href="{{ route('warehouse.inventory') }}" class="px-3 py-2 text-sm font-semibold text-slate-500">清除</a>
</form>

{{-- 重新渲染的注入點。篩選 / 入庫 / 盤點後只換這一塊 --}}
<div id="warehouse-inventory-results">
    @include('partials.warehouse.inventory-results')
</div>
