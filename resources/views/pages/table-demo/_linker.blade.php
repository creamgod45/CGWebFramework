{{--
    Linker 版表格：頁面只先送骨架，表格由 @renderAuto 在載入後取回；之後的排序、篩選、
    換頁、欄位切換都走 Linker（Table::linkerNavigation()），伺服器回 render.fragment 重畫。

    @linker／@renderObject 掛在不會被重畫的外層，表格片段塞在裡面的 #table-demo-*。
    Linker 端點需要登入，未登入時只顯示說明。
--}}
<section class="grid gap-3" aria-labelledby="table-demo-linker-heading">
    <h2 id="table-demo-linker-heading" class="text-xl font-semibold">Linker 版本：動態載入表格</h2>
    <p class="text-sm text-slate-600 dark:text-slate-300">
        下面兩張表跟「訂單明細」是同一份設定，差別在互動方式：頁面先送骨架，表格在載入後才向伺服器取回；
        排序、篩選、換頁、切換欄位都不換頁，由 Linker 呼叫伺服器後只重畫表格。
    </p>

    @guest
        <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200">
            Linker 端點需要登入。<a class="font-medium underline" href="{{ route('login') }}">登入</a>後即可使用這兩個版本。
        </p>
    @else
        <div class="grid gap-8">
            <section class="grid gap-3"
                     @linker('tableDemoStateless')
                     @renderObject('tableDemoStateless', ['render', 'state:read', 'state:write'])
                     data-state-init="statelessQuery=（預設狀態）">
                <h3 class="text-lg font-semibold">Stateless：狀態跟著每次請求</h3>
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    伺服器不記任何東西；每次操作都把完整的表格狀態送上去，伺服器照著重畫。重新整理頁面就回到預設狀態。
                </p>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    最近一次送出的狀態：<code class="break-all" data-state-text="statelessQuery">（預設狀態）</code>
                </p>
                <div id="table-demo-stateless" aria-busy="true"
                     @renderAuto(\App\Http\Controllers\TableDemoController::class, 'components', ['mode' => 'stateless'])>
                    {{ \App\Component\Skeleton\Skeleton::make('載入 Stateless 表格')->lines(8) }}
                </div>
            </section>

            <section class="grid gap-3"
                     @linker('tableDemoStateful')
                     @renderObject('tableDemoStateful', ['render', 'state:read', 'state:write'])
                     data-state-init="statefulQuery=（預設狀態） statefulSteps=0 statefulCanGoBack=false">
                <h3 class="text-lg font-semibold">Stateful：狀態存在伺服器</h3>
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    伺服器的 Linker instance 記得目前狀態與走過的每一步，所以「上一步」和「重新載入」不必由瀏覽器帶任何參數。
                    重新整理頁面會建立新的 instance，回到預設狀態。
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="cg-action cg-button cg-action--outline cg-action--neutral cg-action--sm"
                            data-linker-call="back" data-state-show="statefulCanGoBack">上一步</button>
                    <button type="button" class="cg-action cg-button cg-action--outline cg-action--neutral cg-action--sm"
                            data-linker-call="refresh" data-linker-refresh-on-reconnect>依伺服器狀態重新載入</button>
                    <button type="button" class="cg-action cg-button cg-action--ghost cg-action--neutral cg-action--sm"
                            data-linker-call="reset">重設</button>
                    <span class="text-xs text-slate-500 dark:text-slate-400">
                        伺服器記住 <span data-state-text="statefulSteps">0</span> 步；目前狀態：<code class="break-all" data-state-text="statefulQuery">（預設狀態）</code>
                    </span>
                </div>
                <div id="table-demo-stateful" aria-busy="true"
                     @renderAuto(\App\Http\Controllers\TableDemoController::class, 'components', ['mode' => 'stateful'])>
                    {{ \App\Component\Skeleton\Skeleton::make('載入 Stateful 表格')->lines(8) }}
                </div>
            </section>
        </div>

        <noscript>
            <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                Linker 版表格在頁面載入後才向伺服器取得，請啟用 JavaScript；上方的「訂單明細」不需要 JavaScript 也能使用。
            </p>
        </noscript>
    @endguest
</section>
