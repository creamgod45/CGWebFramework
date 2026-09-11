@extends('layouts.base-ui-layout')

@section('body')
<div class="min-h-screen bg-slate-50 text-slate-900">
    @include('pages.warehouse._nav')
    <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        @include('pages.warehouse._messages')
        <div class="mb-7 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-bold uppercase tracking-[.18em] text-indigo-600">Operations control center</p>
                <h1 class="mt-1 text-3xl font-black tracking-tight">倉儲與生產營運總覽</h1>
                <p class="mt-2 text-slate-500">庫存、申請、投料與完工入庫的單一作業入口。</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('warehouse.material-requests.create') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold hover:bg-slate-100">新增物料申請</a>
                <a href="{{ route('warehouse.production-orders.create') }}" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">建立製令</a>
            </div>
        </div>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-6">
            @foreach([
                ['倉庫', $warehouseCount, '座'], ['有效品項', $skuCount, '項'], ['可用庫存', number_format($availableQuantity), '單位'],
                ['低庫存', $lowStockCount, '項'], ['待處理申請', $pendingRequestCount, '張'], ['進行中製令', $activeProductionCount, '張'],
            ] as [$label, $value, $unit])
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-semibold text-slate-500">{{ $label }}</p>
                    <p class="mt-2 text-3xl font-black">{{ $value }}</p>
                    <p class="text-xs text-slate-400">{{ $unit }}</p>
                </div>
            @endforeach
        </section>

        <div class="mt-7 grid gap-6 lg:grid-cols-[1.35fr_.85fr]">
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                    <h2 class="font-black">最新庫存異動</h2>
                    <a href="{{ route('warehouse.movements') }}" class="text-sm font-bold text-indigo-600">查看全部 →</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">時間</th><th class="px-5 py-3">品項</th><th class="px-5 py-3">倉庫</th><th class="px-5 py-3 text-right">異動</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                        @forelse($recentMovements as $movement)
                            <tr><td class="whitespace-nowrap px-5 py-3 text-slate-500">{{ $movement->occurred_at->format('m/d H:i') }}</td><td class="px-5 py-3"><strong>{{ $movement->product->sku }}</strong><br><span class="text-xs text-slate-500">{{ $movement->product->name }}</span></td><td class="px-5 py-3">{{ $movement->warehouse->name }}</td><td class="px-5 py-3 text-right font-black {{ $movement->quantity_delta > 0 ? 'text-emerald-600' : 'text-rose-600' }}">{{ $movement->quantity_delta > 0 ? '+' : '' }}{{ number_format($movement->quantity_delta) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-10 text-center text-slate-400">尚無庫存異動</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="mb-4 flex items-center justify-between"><h2 class="font-black">待辦製令</h2><a href="{{ route('warehouse.production-orders.index') }}" class="text-sm font-bold text-indigo-600">全部 →</a></div>
                <div class="space-y-3">
                    @forelse($urgentOrders as $order)
                        <a href="{{ route('warehouse.production-orders.show', $order) }}" class="block rounded-xl border border-slate-200 p-4 transition hover:border-indigo-300 hover:bg-indigo-50/40">
                            <div class="flex justify-between gap-3"><strong>{{ $order->number }}</strong>@include('pages.warehouse._status', ['status' => $order->status])</div>
                            <p class="mt-1 text-sm text-slate-600">{{ $order->product->name }} · {{ number_format($order->planned_quantity) }} {{ $order->product->unit }}</p>
                            <p class="mt-2 text-xs font-semibold {{ $order->due_date->isPast() ? 'text-rose-600' : 'text-slate-400' }}">交期 {{ $order->due_date->format('Y/m/d') }} · {{ $order->warehouse->name }}</p>
                        </a>
                    @empty
                        <p class="py-10 text-center text-sm text-slate-400">目前沒有待辦製令</p>
                    @endforelse
                </div>
            </section>
        </div>
    </main>
</div>
@endsection
