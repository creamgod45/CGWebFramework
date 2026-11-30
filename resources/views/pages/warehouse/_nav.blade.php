<header class="border-b border-slate-200 bg-white">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-2 px-4 py-4 sm:px-6 lg:px-8">
        <a href="{{ route('warehouse.index') }}" class="mr-5 text-lg font-black tracking-tight text-slate-950">FlowStock</a>
        @foreach([
            'warehouse.index' => '總覽',
            'warehouse.inventory' => '即時庫存',
            'warehouse.material-requests.index' => '物料申請',
            'warehouse.production-orders.index' => '生產製令',
            'warehouse.movements' => '異動帳',
            'warehouse.catalog' => '主檔與 BOM',
        ] as $routeName => $label)
            <a href="{{ route($routeName) }}"
               class="rounded-lg px-3 py-2 text-sm font-semibold {{ request()->routeIs($routeName) || ($routeName !== 'warehouse.index' && request()->routeIs(str_replace('.index', '.*', $routeName))) ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-950' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>
</header>
