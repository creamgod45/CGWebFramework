@extends('layouts.base-ui-layout')

@section('body')
@php($typeLabels = ['material' => '原料', 'finished_good' => '成品', 'consumable' => '耗材'])
<div class="min-h-screen bg-slate-50 text-slate-900">
    @include('pages.warehouse._nav')
    <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        @include('pages.warehouse._messages')
        <div class="mb-6"><h1 class="text-3xl font-black">主檔與 BOM</h1><p class="mt-1 text-slate-500">維護倉庫、物料、耗材、成品，以及成品的標準用料。</p></div>

        <div class="mb-7 grid gap-6 lg:grid-cols-2">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-black">建立倉庫</h2><form method="post" action="{{ route('warehouse.catalog.warehouses.store') }}" class="mt-4 grid gap-3 sm:grid-cols-3">@csrf<label class="text-sm font-semibold">代碼<input name="code" required maxlength="16" class="mt-1 w-full rounded-xl border-slate-300" placeholder="TNN-01"></label><label class="text-sm font-semibold">名稱<input name="name" required maxlength="128" class="mt-1 w-full rounded-xl border-slate-300"></label><label class="text-sm font-semibold">城市<input name="city" required maxlength="64" class="mt-1 w-full rounded-xl border-slate-300"></label><button class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white sm:col-span-3">新增倉庫</button></form><div class="mt-4 flex flex-wrap gap-2">@foreach($warehouses as $warehouse)<span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold">{{ $warehouse->code }} · {{ $warehouse->name }}</span>@endforeach</div></section>
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><h2 class="font-black">建立品項</h2><form method="post" action="{{ route('warehouse.catalog.products.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2">@csrf<label class="text-sm font-semibold">SKU<input name="sku" required maxlength="32" class="mt-1 w-full rounded-xl border-slate-300"></label><label class="text-sm font-semibold">名稱<input name="name" required maxlength="160" class="mt-1 w-full rounded-xl border-slate-300"></label><label class="text-sm font-semibold">類型<select name="type" required class="mt-1 w-full rounded-xl border-slate-300"><option value="material">原料</option><option value="consumable">耗材</option><option value="finished_good">成品</option></select></label><label class="text-sm font-semibold">分類<input name="category" required maxlength="64" class="mt-1 w-full rounded-xl border-slate-300"></label><label class="text-sm font-semibold">單位<input name="unit" required maxlength="16" class="mt-1 w-full rounded-xl border-slate-300" placeholder="個／公斤"></label><label class="text-sm font-semibold">單位重量（g）<input type="number" name="unit_weight_grams" required min="0" value="0" class="mt-1 w-full rounded-xl border-slate-300"></label><label class="text-sm font-semibold">安全庫存<input type="number" name="minimum_stock" required min="0" value="0" class="mt-1 w-full rounded-xl border-slate-300"></label><button class="self-end rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white">新增品項</button></form></section>
        </div>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"><div class="border-b border-slate-200 px-5 py-4"><h2 class="font-black">品項與物料清單</h2></div><div class="divide-y divide-slate-100">
            @foreach($products as $product)
                <details class="group p-5" @if($product->type === 'finished_good' && $product->bomItems->isEmpty()) open @endif><summary class="flex cursor-pointer list-none flex-wrap items-center gap-3"><strong class="min-w-36">{{ $product->sku }}</strong><span class="flex-1 text-slate-600">{{ $product->name }}</span><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold">{{ $typeLabels[$product->type] ?? $product->type }}</span><span class="text-sm text-slate-500">安全庫存 {{ number_format($product->minimum_stock) }} {{ $product->unit }}</span><span class="font-bold text-indigo-600">{{ $product->type === 'finished_good' ? '編輯 BOM' : '詳細' }} ＋</span></summary>
                    <div class="mt-4 rounded-xl bg-slate-50 p-4 text-sm"><p>分類：{{ $product->category }}　單位重量：{{ number_format($product->unit_weight_grams) }} g　狀態：{{ $product->active ? '啟用' : '停用' }}</p>
                    @if($product->type === 'finished_good')
                        <form method="post" action="{{ route('warehouse.catalog.bom.update', $product) }}" class="mt-4">@csrf
                            <div class="grid gap-2 text-xs font-bold uppercase text-slate-500 sm:grid-cols-[1fr_10rem_9rem]"> <span>物料</span><span>每單位用量</span><span>耗損率 %</span></div>
                            @for($i = 0; $i < max(4, $product->bomItems->count()); $i++)
                                @php($bom = $product->bomItems->get($i))
                                <div class="mt-2 grid gap-2 sm:grid-cols-[1fr_10rem_9rem]"><select name="items[{{ $i }}][material_id]" class="rounded-lg border-slate-300"><option value="">選擇物料</option>@foreach($materials as $material)<option value="{{ $material->id }}" @selected($bom?->material_id === $material->id)>{{ $material->sku }} · {{ $material->name }}</option>@endforeach</select><input type="number" step="0.0001" min="0.0001" name="items[{{ $i }}][quantity]" value="{{ $bom?->quantity }}" class="rounded-lg border-slate-300"><input type="number" step="0.01" min="0" max="100" name="items[{{ $i }}][scrap_rate]" value="{{ $bom?->scrap_rate ?? 0 }}" class="rounded-lg border-slate-300"></div>
                            @endfor
                            <p class="mt-2 text-xs text-slate-500">未使用的列請保持空白。</p><button class="mt-3 rounded-xl bg-indigo-600 px-4 py-2 text-sm font-bold text-white">儲存 BOM</button>
                        </form>
                    @endif</div>
                </details>
            @endforeach
        </div></section>
    </main>
</div>
@endsection
