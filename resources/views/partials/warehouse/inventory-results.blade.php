{{--
    即時庫存的結果表格。兩個入口：
      1. partials/warehouse/inventory 的 @include（頁面載入後那一趟）
      2. renderCallSafely(mode=inventory-results) —— linker 篩選 / 入庫 / 盤點後重畫

    盤點送出帶 page：成功後停在原本那一頁，調整的那一列還看得到。
--}}
<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="overflow-x-auto"><table class="min-w-full text-sm">
        <thead class="bg-slate-100 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">倉庫</th><th class="px-4 py-3">品項</th><th class="px-4 py-3">批號／效期</th><th class="px-4 py-3 text-right">現有</th><th class="px-4 py-3 text-right">保留</th><th class="px-4 py-3 text-right">可用</th><th class="px-4 py-3">盤點</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse($stocks as $stock)
            <tr class="hover:bg-slate-50">
                <td class="px-4 py-3"><strong>{{ $stock->warehouse->code }}</strong><br><span class="text-xs text-slate-500">{{ $stock->warehouse->name }}</span></td>
                <td class="px-4 py-3"><strong>{{ $stock->product->sku }}</strong><br><span class="text-xs text-slate-500">{{ $stock->product->name }}</span></td>
                <td class="px-4 py-3">{{ $stock->batch_number }}<br><span class="text-xs {{ $stock->expires_at?->isPast() ? 'font-bold text-rose-600' : 'text-slate-500' }}">{{ $stock->expires_at?->format('Y/m/d') ?? '無效期' }}</span></td>
                <td class="px-4 py-3 text-right font-black">{{ number_format($stock->quantity) }}</td>
                <td class="px-4 py-3 text-right text-amber-600">{{ number_format($stock->reserved_quantity) }}</td>
                <td class="px-4 py-3 text-right font-black text-emerald-700">{{ number_format($stock->availableQuantity()) }}</td>
                <td class="px-4 py-3">
                    <details>
                        <summary class="cursor-pointer text-xs font-bold text-indigo-600">調整</summary>
                        <form method="post" action="{{ route('warehouse.inventory.adjust', $stock) }}" class="mt-2 flex min-w-72 flex-wrap gap-2">
                            @csrf
                            <input type="number" name="new_quantity" min="0" value="{{ $stock->quantity }}" aria-label="盤點後數量" class="w-24 rounded-lg border-slate-300 text-sm">
                            <input name="note" required placeholder="盤點原因" aria-label="盤點原因" class="w-36 rounded-lg border-slate-300 text-sm">
                            <button type="submit"
                                    data-linker-call="adjust"
                                    data-linker-args="new_quantity,note,warehouse,q"
                                    data-linker-extra="{{ json_encode(['stock' => $stock->id, 'page' => $stocks->currentPage()]) }}"
                                    class="rounded-lg bg-slate-900 px-3 text-xs font-bold text-white">送出</button>
                        </form>
                    </details>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="px-4 py-12 text-center text-slate-400">目前沒有符合條件的庫存</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="border-t border-slate-200 p-4">
        {{ $stocks->links('components.pagination.render-blade', [
            'render' => \App\Http\Controllers\WarehouseController::class,
            'params' => ['mode' => 'inventory-results'] + $filters,
            'target' => '#warehouse-inventory-results',
        ]) }}
    </div>
</div>
