@extends('layouts.base-ui-layout')

@section('body')
<div class="min-h-screen bg-slate-50 text-slate-900">
    @include('pages.warehouse._nav')
    {{--
        @linker       —— WarehouseLinker（stateless）：篩選、入庫、盤點
        @renderObject —— 授權 @renderAuto、分頁連結與 linker 回寫狀態

        兩者掛在不會被重畫的外層；資料片段與 results 都插在裡面。
    --}}
    <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8"
          @linker('warehouse')
          @renderObject('warehouseInventory', ['render', 'state:read', 'state:write'])>
        @include('pages.warehouse._messages')
        <div class="mb-6"><h1 class="text-3xl font-black">即時庫存</h1><p class="mt-1 text-slate-500">依倉庫、品項與批號管理庫存；可用量＝現有量－保留量。</p></div>

        {{-- 骨架先到；載入後一趟 render-blade 取回入庫表單選項、篩選列與第一頁庫存 --}}
        <div id="warehouse-inventory" aria-busy="true"
             @renderAuto(\App\Http\Controllers\WarehouseController::class, 'components', ['mode' => 'inventory'] + $filters)>
            @include('pages.warehouse._skeleton', ['variant' => 'table', 'columns' => 7, 'toolbar' => true])
        </div>

        @include('pages.warehouse._noscript')
    </main>
</div>
@endsection
