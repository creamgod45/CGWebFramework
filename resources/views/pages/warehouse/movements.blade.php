@extends('layouts.base-ui-layout')

@section('body')
@php($movementTypes = ['receipt' => '一般入庫', 'adjustment' => '盤點調整', 'material_issue' => '申請領料', 'production_consume' => '製令投料', 'production_output' => '完工入庫', 'issue' => '一般出庫'])
<div class="min-h-screen bg-slate-50 text-slate-900">
    @include('pages.warehouse._nav')
    <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        @include('pages.warehouse._messages')
        <div class="mb-6"><h1 class="text-3xl font-black">庫存異動帳</h1><p class="mt-1 text-slate-500">每筆數量變化都保留操作人、批號、來源單據與批次結餘。</p></div>
        <form method="get" class="mb-5 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 md:grid-cols-4">
            <select name="warehouse" class="rounded-xl border-slate-300 text-sm"><option value="">全部倉庫</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected(($filters['warehouse'] ?? '') == $warehouse->id)>{{ $warehouse->name }}</option>@endforeach</select>
            <select name="product" class="rounded-xl border-slate-300 text-sm"><option value="">全部品項</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected(($filters['product'] ?? '') == $product->id)>{{ $product->sku }} · {{ $product->name }}</option>@endforeach</select>
            <select name="type" class="rounded-xl border-slate-300 text-sm"><option value="">全部類型</option>@foreach($movementTypes as $key => $label)<option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ $label }}</option>@endforeach</select>
            <button class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white">篩選紀錄</button>
        </form>
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-slate-100 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">異動單號／時間</th><th class="px-4 py-3">類型</th><th class="px-4 py-3">倉庫／品項</th><th class="px-4 py-3">批號</th><th class="px-4 py-3 text-right">異動量</th><th class="px-4 py-3 text-right">批次結餘</th><th class="px-4 py-3">操作人／備註</th></tr></thead>
                <tbody class="divide-y divide-slate-100">@forelse($movements as $movement)<tr><td class="whitespace-nowrap px-4 py-3"><strong>{{ $movement->number }}</strong><br><span class="text-xs text-slate-500">{{ $movement->occurred_at->format('Y/m/d H:i:s') }}</span></td><td class="px-4 py-3">{{ $movementTypes[$movement->type] ?? $movement->type }}</td><td class="px-4 py-3">{{ $movement->warehouse->code }} · {{ $movement->product->sku }}<br><span class="text-xs text-slate-500">{{ $movement->product->name }}</span></td><td class="px-4 py-3">{{ $movement->batch_number }}</td><td class="px-4 py-3 text-right text-base font-black {{ $movement->quantity_delta > 0 ? 'text-emerald-600' : 'text-rose-600' }}">{{ $movement->quantity_delta > 0 ? '+' : '' }}{{ number_format($movement->quantity_delta) }}</td><td class="px-4 py-3 text-right font-bold">{{ number_format($movement->balance_after) }}</td><td class="px-4 py-3">{{ $movement->creator?->name ?? '系統' }}<br><span class="text-xs text-slate-500">{{ $movement->note ?: '—' }}</span></td></tr>@empty<tr><td colspan="7" class="px-4 py-12 text-center text-slate-400">尚無異動紀錄</td></tr>@endforelse</tbody>
            </table></div><div class="border-t border-slate-200 p-4">{{ $movements->links() }}</div>
        </div>
    </main>
</div>
@endsection
