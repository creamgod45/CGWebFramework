@extends('layouts.base-ui-layout')
@php
    use App\Http\Controllers\RenderDemoController;
@endphp
@section('body')
    <div class="cg-demo">
        <h1 class="cg-demo-title">renderBlade 四種 method 實測</h1>

        <p class="cg-demo-note">
            每個片段都會回報伺服器渲染時間、inline script 是否執行、以及事件是否重新綁定。
            綠字代表 script 有跑；密碼欄位的眼睛按得動代表 <code>data-cg-event</code> 重綁成功。
        </p>

        <div class="cg-demo-actions">
            <button type="button"
                    class="form-input-button fit"
                    data-cg-event="renderBlade"
                    data-render-name="{{ RenderDemoController::class }}"
                    data-render-method="components"
                    data-render-target="#demo-components"
                    data-param-title="components">components</button>

            <button type="button"
                    class="form-input-button fit"
                    data-cg-event="renderBlade"
                    data-render-name="{{ RenderDemoController::class }}"
                    data-render-method="toast"
                    data-param-title="toast">toast</button>

            <button type="button"
                    class="form-input-button fit"
                    data-cg-event="renderBlade"
                    data-render-name="{{ RenderDemoController::class }}"
                    data-render-method="isolated"
                    data-render-target="#demo-isolated"
                    data-param-title="isolated">isolated</button>

            <button type="button"
                    class="form-input-button fit"
                    data-cg-event="renderBlade"
                    data-render-name="{{ RenderDemoController::class }}"
                    data-render-method="page"
                    data-param-title="page">page（會蓋掉整頁）</button>
        </div>

        <section class="cg-demo-slot">
            <h2>components → 換掉 target 的 innerHTML</h2>
            <div id="demo-components" class="cg-demo-target">尚未渲染</div>
        </section>

        <section class="cg-demo-slot">
            <h2>isolated → 塞進 shadow root</h2>
            <p class="cg-demo-note">
                shadow root 內拿不到頁面的 Tailwind，樣式會是瀏覽器預設值 —— 這就是隔離生效的證據。
            </p>
            <div id="demo-isolated" class="cg-demo-target">尚未渲染</div>
        </section>

        <section class="cg-demo-slot">
            <h2>白名單驗證</h2>
            <p class="cg-demo-note">
                下面這顆指向沒有 <code>CanRenderCallSafely</code> 的 Controller，應該被
                <code>ViewControllerCallableRule</code> 擋下，回 422 並在 console 看到錯誤。
            </p>
            <button type="button"
                    class="form-input-button fit"
                    data-cg-event="renderBlade"
                    data-render-name="{{ \App\Http\Controllers\CustomerController::class }}"
                    data-render-method="components"
                    data-render-target="#demo-components">應該失敗</button>
        </section>
    </div>

    <script>
        // 頁面自己的程式碼可以掛在這個事件上，接手剛插入的節點
        document.addEventListener('cg:rendered', function (e) {
            console.log('cg:rendered', e.detail.method, e.detail.root);
        });
    </script>
@endsection
