@extends('layouts.base-ui-layout')

@section('body')
<div class="min-h-screen bg-slate-50 text-slate-900">
    @include('pages.warehouse._nav')
    <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        @include('pages.warehouse._messages')
        <div class="mb-6"><h1 class="text-3xl font-black">即時庫存</h1><p class="mt-1 text-slate-500">依倉庫、品項與批號管理庫存；可用量＝現有量－保留量。</p></div>

        <details class="mb-6 rounded-2xl border border-indigo-200 bg-indigo-50/60 p-5" @if($errors->any()) open @endif>
            <summary class="cursor-pointer font-black text-indigo-900">＋ 採購入庫／其他入庫</summary>
            <form method="post" action="{{ route('warehouse.inventory.receive') }}" class="mt-5 grid gap-4 md:grid-cols-3">
                @csrf
                <label class="text-sm font-semibold">倉庫<select name="warehouse_id" required class="mt-1 w-full rounded-xl border-slate-300"><option value="">請選擇</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected(old('warehouse_id') == $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>@endforeach</select></label>
                <label class="text-sm font-semibold">品項<select name="inventory_product_id" required class="mt-1 w-full rounded-xl border-slate-300"><option value="">請選擇</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected(old('inventory_product_id') == $product->id)>{{ $product->sku }} · {{ $product->name }}</option>@endforeach</select></label>
                <label class="text-sm font-semibold">批號<input name="batch_number" value="{{ old('batch_number') }}" required maxlength="48" class="mt-1 w-full rounded-xl border-slate-300" placeholder="LOT-20260911-01"></label>
                <label class="text-sm font-semibold">數量<input type="number" name="quantity" value="{{ old('quantity') }}" required min="1" class="mt-1 w-full rounded-xl border-slate-300"></label>
                <label class="text-sm font-semibold">有效日期（選填）<input type="date" name="expires_at" value="{{ old('expires_at') }}" class="mt-1 w-full rounded-xl border-slate-300"></label>
                <label class="text-sm font-semibold">備註<input name="note" value="{{ old('note') }}" maxlength="500" class="mt-1 w-full rounded-xl border-slate-300" placeholder="採購單號／來源"></label>
                <div class="md:col-span-3"><button class="rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">確認入庫</button></div>
            </form>
        </details>

        <form method="get" class="mb-5 flex flex-wrap gap-3 rounded-2xl border border-slate-200 bg-white p-4">
            <select name="warehouse" class="rounded-xl border-slate-300 text-sm"><option value="">全部倉庫</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected(($filters['warehouse'] ?? '') == $warehouse->id)>{{ $warehouse->name }}</option>@endforeach</select>
            <input name="q" value="{{ $filters['q'] ?? '' }}" class="min-w-64 rounded-xl border-slate-300 text-sm" placeholder="搜尋 SKU 或品名">
            <button class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white">篩選</button>
            <a href="{{ route('warehouse.inventory') }}" class="px-3 py-2 text-sm font-semibold text-slate-500">清除</a>
        </form>

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto"><table class="min-w-full text-sm">
                <thead class="bg-slate-100 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">倉庫</th><th class="px-4 py-3">品項</th><th class="px-4 py-3">批號／效期</th><th class="px-4 py-3 text-right">現有</th><th class="px-4 py-3 text-right">保留</th><th class="px-4 py-3 text-right">可用</th><th class="px-4 py-3">盤點</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($stocks as $stock)
                    <tr class="hover:bg-slate-50"><td class="px-4 py-3"><strong>{{ $stock->warehouse->code }}</strong><br><span class="text-xs text-slate-500">{{ $stock->warehouse->name }}</span></td><td class="px-4 py-3"><strong>{{ $stock->product->sku }}</strong><br><span class="text-xs text-slate-500">{{ $stock->product->name }}</span></td><td class="px-4 py-3">{{ $stock->batch_number }}<br><span class="text-xs {{ $stock->expires_at?->isPast() ? 'font-bold text-rose-600' : 'text-slate-500' }}">{{ $stock->expires_at?->format('Y/m/d') ?? '無效期' }}</span></td><td class="px-4 py-3 text-right font-black">{{ number_format($stock->quantity) }}</td><td class="px-4 py-3 text-right text-amber-600">{{ number_format($stock->reserved_quantity) }}</td><td class="px-4 py-3 text-right font-black text-emerald-700">{{ number_format($stock->availableQuantity()) }}</td><td class="px-4 py-3"><details><summary class="cursor-pointer text-xs font-bold text-indigo-600">調整</summary><form method="post" action="{{ route('warehouse.inventory.adjust', $stock) }}" class="mt-2 flex min-w-72 gap-2">@csrf<input type="number" name="new_quantity" min="0" value="{{ $stock->quantity }}" class="w-24 rounded-lg border-slate-300 text-sm"><input name="note" required placeholder="盤點原因" class="w-36 rounded-lg border-slate-300 text-sm"><button class="rounded-lg bg-slate-900 px-3 text-xs font-bold text-white">送出</button></form></details></td></tr>
                @empty<tr><td colspan="7" class="px-4 py-12 text-center text-slate-400">目前沒有符合條件的庫存</td></tr>@endforelse
                </tbody>
            </table></div>
            <div class="border-t border-slate-200 p-4">{{ $stocks->links() }}</div>
        </div>
    </main>
</div>
@endsection
