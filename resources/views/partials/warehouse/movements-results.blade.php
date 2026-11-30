{{--
    異動帳的結果表格。兩個入口：
      1. partials/warehouse/movements 的 @include（頁面載入後那一趟）
      2. renderCallSafely(mode=movements-results) —— 篩選、換頁
--}}
<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-slate-100 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">異動單號／時間</th><th class="px-4 py-3">類型</th><th class="px-4 py-3">倉庫／品項</th><th class="px-4 py-3">批號</th><th class="px-4 py-3 text-right">異動量</th><th class="px-4 py-3 text-right">批次結餘</th><th class="px-4 py-3">操作人／備註</th></tr></thead>
        <tbody class="divide-y divide-slate-100">@forelse($movements as $movement)<tr><td class="whitespace-nowrap px-4 py-3"><strong>{{ $movement->number }}</strong><br><span class="text-xs text-slate-500">{{ $movement->occurred_at->format('Y/m/d H:i:s') }}</span></td><td class="px-4 py-3">{{ \App\Models\StockMovement::TYPES[$movement->type] ?? $movement->type }}</td><td class="px-4 py-3">{{ $movement->warehouse->code }} · {{ $movement->product->sku }}<br><span class="text-xs text-slate-500">{{ $movement->product->name }}</span></td><td class="px-4 py-3">{{ $movement->batch_number }}</td><td class="px-4 py-3 text-right text-base font-black {{ $movement->quantity_delta > 0 ? 'text-emerald-600' : 'text-rose-600' }}">{{ $movement->quantity_delta > 0 ? '+' : '' }}{{ number_format($movement->quantity_delta) }}</td><td class="px-4 py-3 text-right font-bold">{{ number_format($movement->balance_after) }}</td><td class="px-4 py-3">{{ $movement->creator?->name ?? '系統' }}<br><span class="text-xs text-slate-500">{{ $movement->note ?: '—' }}</span></td></tr>@empty<tr><td colspan="7" class="px-4 py-12 text-center text-slate-400">尚無異動紀錄</td></tr>@endforelse</tbody>
    </table></div>
    <div class="border-t border-slate-200 p-4">
        {{ $movements->links('components.pagination.render-blade', [
            'render' => \App\Http\Controllers\WarehouseController::class,
            'params' => ['mode' => 'movements-results'] + $filters,
            'target' => '#warehouse-movements-results',
        ]) }}
    </div>
</div>
