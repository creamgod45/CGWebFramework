@extends('layouts.base-ui-layout')

@section('body')
<div class="min-h-screen bg-slate-50 text-slate-900">
    @include('pages.warehouse._nav')
    <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8"
          @renderObject('warehouseDashboard', ['render'])>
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

        {{-- 骨架先到；頁面載入後一趟 render-blade 取回全部指標與清單（WarehouseController::dashboardData） --}}
        <div id="warehouse-dashboard" aria-busy="true"
             @renderAuto(\App\Http\Controllers\WarehouseController::class, 'components', ['mode' => 'dashboard'])>
            @include('pages.warehouse._skeleton', ['variant' => 'dashboard'])
        </div>

        @include('pages.warehouse._noscript')
    </main>
</div>
@endsection
