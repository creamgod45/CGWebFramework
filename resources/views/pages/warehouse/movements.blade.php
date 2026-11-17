@extends('layouts.base-ui-layout')

@section('body')
<div class="min-h-screen bg-slate-50 text-slate-900">
    @include('pages.warehouse._nav')
    <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8"
          @linker('warehouse')
          @renderObject('warehouseMovements', ['render', 'state:read', 'state:write'])>
        @include('pages.warehouse._messages')
        <div class="mb-6"><h1 class="text-3xl font-black">庫存異動帳</h1><p class="mt-1 text-slate-500">每筆數量變化都保留操作人、批號、來源單據與批次結餘。</p></div>

        {{-- 骨架先到；載入後一趟 render-blade 取回篩選選項與第一頁異動 --}}
        <div id="warehouse-movements" aria-busy="true"
             @renderAuto(\App\Http\Controllers\WarehouseController::class, 'components', ['mode' => 'movements'] + $filters)>
            @include('pages.warehouse._skeleton', ['variant' => 'table', 'columns' => 7])
        </div>

        @include('pages.warehouse._noscript')
    </main>
</div>
@endsection
