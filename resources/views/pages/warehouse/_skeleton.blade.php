{{--
    資料片段到達前的佔位骨架。

    只有版面、沒有資料 —— 骨架頁的 GET 不查倉儲資料表，瀏覽器先畫出
    這一份，@renderAuto 取回資料片段後整塊換掉。

    $variant：dashboard（指標卡 + 兩欄）| table（篩選列 + 表格）
    $toolbar：table 模式上方要不要多一條（庫存頁的入庫表單）
--}}
@php
    $variant ??= 'table';
    $columns ??= 6;
    $rows ??= 8;
    $toolbar ??= false;
    $bar = 'block rounded bg-slate-200 animate-pulse';
@endphp
<p class="sr-only" role="status">資料載入中…</p>

<div aria-hidden="true">
@if($variant === 'dashboard')
    <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-6">
        @for($i = 0; $i < 6; $i++)
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <span class="{{ $bar }} h-4 w-16"></span>
                <span class="{{ $bar }} mt-3 h-8 w-20"></span>
                <span class="{{ $bar }} mt-2 h-3 w-8"></span>
            </div>
        @endfor
    </section>

    <div class="mt-7 grid gap-6 lg:grid-cols-[1.35fr_.85fr]">
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-5 py-4"><span class="{{ $bar }} h-5 w-28"></span></div>
            <div class="divide-y divide-slate-100">
                @for($i = 0; $i < 8; $i++)
                    <div class="flex items-center gap-4 px-5 py-4">
                        <span class="{{ $bar }} h-4 w-20"></span>
                        <span class="{{ $bar }} h-4 flex-1"></span>
                        <span class="{{ $bar }} h-4 w-24"></span>
                        <span class="{{ $bar }} h-4 w-12"></span>
                    </div>
                @endfor
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <span class="{{ $bar }} mb-4 h-5 w-20"></span>
            <div class="space-y-3">
                @for($i = 0; $i < 4; $i++)
                    <div class="rounded-xl border border-slate-200 p-4">
                        <span class="{{ $bar }} h-4 w-32"></span>
                        <span class="{{ $bar }} mt-2 h-3 w-48"></span>
                        <span class="{{ $bar }} mt-3 h-3 w-24"></span>
                    </div>
                @endfor
            </div>
        </section>
    </div>
@else
    @if($toolbar)
        <div class="mb-6 rounded-2xl border border-indigo-200 bg-indigo-50/60 p-5"><span class="block h-5 w-48 animate-pulse rounded bg-indigo-200"></span></div>
    @endif

    <div class="mb-5 flex flex-wrap gap-3 rounded-2xl border border-slate-200 bg-white p-4">
        <span class="{{ $bar }} h-9 w-40 rounded-xl"></span>
        <span class="{{ $bar }} h-9 w-64 rounded-xl"></span>
        <span class="{{ $bar }} h-9 w-20 rounded-xl"></span>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex gap-6 bg-slate-100 px-4 py-3">
            @for($c = 0; $c < $columns; $c++)<span class="block h-3 flex-1 animate-pulse rounded bg-slate-300"></span>@endfor
        </div>
        <div class="divide-y divide-slate-100">
            @for($r = 0; $r < $rows; $r++)
                <div class="flex gap-6 px-4 py-4">
                    @for($c = 0; $c < $columns; $c++)<span class="{{ $bar }} h-4 flex-1"></span>@endfor
                </div>
            @endfor
        </div>
    </div>
@endif
</div>
