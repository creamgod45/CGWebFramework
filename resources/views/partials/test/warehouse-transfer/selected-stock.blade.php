@if($stock)
    <article class="grid gap-3 rounded-xl border border-indigo-200 bg-indigo-50 p-4 text-sm dark:border-indigo-900 dark:bg-indigo-950/30 sm:grid-cols-4">
        <div><span class="block text-xs text-slate-500">SKU</span><strong>{{ $stock->product->sku }}</strong></div>
        <div><span class="block text-xs text-slate-500">批次</span><strong>{{ $stock->batch_number }}</strong></div>
        <div><span class="block text-xs text-slate-500">可調撥</span><strong>{{ $stock->availableQuantity() }} {{ $stock->product->unit }}</strong></div>
        <div><span class="block text-xs text-slate-500">單位重量</span><strong>{{ number_format($stock->product->unit_weight_grams / 1000, 2) }} kg</strong></div>
    </article>
@else
    <div class="rounded-xl border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500 dark:border-slate-700">
        尚未選擇商品批次
    </div>
@endif
