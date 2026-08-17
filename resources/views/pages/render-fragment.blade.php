@php
    // 每次渲染都給一組唯一 id，四種 method 同時存在時才不會互相搶
    $uid = 'frag-'.Str::random(6);
@endphp
<div class="cg-fragment" id="{{ $uid }}">
    <p><strong>method：</strong>{{ $method }}</p>
    <p><strong>params.title：</strong>{{ $title }}</p>
    <p><strong>伺服器渲染時間：</strong>{{ $renderedAt }}</p>

    {{-- 驗證坑一：innerHTML 插入的 script 預設不執行，重建後才會跑 --}}
    <p data-role="script-probe">inline script 沒有執行</p>

    {{-- 驗證坑二：新節點的 data-cg-event 要重新綁定才有作用 --}}
    <x-forms.input-password class="min-w-16" name="demo_password" :maskable="true">
        點眼睛測試事件重綁
    </x-forms.input-password>
</div>

<script>
    (function () {
        // renderBlade 在執行片段 script 期間會把插入點放在 window.cgRenderRoot，
        // shadow DOM 裡 document 查不到節點，只能靠這個
        var root = window.cgRenderRoot || document;
        var probe = root.querySelector('#{{ $uid }} [data-role="script-probe"]');

        if (probe) {
            probe.textContent = 'inline script 有執行：' + new Date().toLocaleTimeString();
            probe.style.color = '#15803d';
        }
    })();
</script>
