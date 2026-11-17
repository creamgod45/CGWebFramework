{{--
    庫存異動帳的資料片段：pages/warehouse/movements 骨架載入後由 @renderAuto 取回。
    篩選走 WarehouseLinker::filterMovements()，只重畫 #warehouse-movements-results。
--}}
<form method="get" action="{{ route('warehouse.movements') }}" class="mb-5 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 md:grid-cols-4">
    <select name="warehouse" aria-label="倉庫" data-linker-call="filterMovements" data-linker-args="warehouse,product,type" class="rounded-xl border-slate-300 text-sm"><option value="">全部倉庫</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected(($filters['warehouse'] ?? null) === $warehouse->id)>{{ $warehouse->name }}</option>@endforeach</select>
    <select name="product" aria-label="品項" data-linker-call="filterMovements" data-linker-args="warehouse,product,type" class="rounded-xl border-slate-300 text-sm"><option value="">全部品項</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected(($filters['product'] ?? null) === $product->id)>{{ $product->sku }} · {{ $product->name }}</option>@endforeach</select>
    <select name="type" aria-label="異動類型" data-linker-call="filterMovements" data-linker-args="warehouse,product,type" class="rounded-xl border-slate-300 text-sm"><option value="">全部類型</option>@foreach(\App\Models\StockMovement::TYPES as $key => $label)<option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ $label }}</option>@endforeach</select>
    <button type="submit" data-linker-call="filterMovements" data-linker-args="warehouse,product,type" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white">篩選紀錄</button>
</form>

{{-- 重新渲染的注入點 --}}
<div id="warehouse-movements-results">
    @include('partials.warehouse.movements-results')
</div>
