@if($stocks->isNotEmpty())
    <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
        @foreach($stocks as $stock)
            <button type="button"
                    class="flex w-full items-center justify-between gap-4 border-b border-slate-100 px-4 py-3 text-left text-sm transition last:border-b-0 hover:bg-indigo-50 dark:border-slate-800 dark:hover:bg-slate-800"
                    data-linker-call="chooseStock"
                    data-linker-args='{"source_warehouse_id": {{ $stock->warehouse_id }}, "warehouse_stock_id": {{ $stock->id }}}'>
                <span>
                    <strong class="block text-slate-900 dark:text-white">{{ $stock->product->sku }} · {{ $stock->product->name }}</strong>
                    <span class="text-xs text-slate-500">{{ $stock->product->category }} · 批次 {{ $stock->batch_number }}</span>
                </span>
                <span class="shrink-0 rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                    可用 {{ $stock->availableQuantity() }} {{ $stock->product->unit }}
                </span>
            </button>
        @endforeach
    </div>
@endif
