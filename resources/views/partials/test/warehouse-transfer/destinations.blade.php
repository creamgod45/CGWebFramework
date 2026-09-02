<label class="grid gap-1.5 text-sm font-medium">
    目的倉庫
    <select name="destination_warehouse_id"
            data-state-bind="destinationWarehouseId"
            data-linker-call="quote"
            data-linker-args="source_warehouse_id,destination_warehouse_id,warehouse_stock_id,quantity,shipping_method"
            @disabled($destinationWarehouses->isEmpty())>
        <option value="">{{ $destinationWarehouses->isEmpty() ? '請先選擇來源倉' : '請選擇目的倉' }}</option>
        @foreach($destinationWarehouses as $warehouse)
            <option value="{{ $warehouse->id }}">{{ $warehouse->code }} · {{ $warehouse->name }}</option>
        @endforeach
    </select>
</label>
