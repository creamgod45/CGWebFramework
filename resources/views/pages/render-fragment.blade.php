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

    {{-- 驗證坑三：片段被換掉後 JS 變數會歸零，狀態要放在 renderBlade.state --}}
    <p data-role="state-probe">尚未讀取狀態</p>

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

        // 這一份狀態只在瀏覽器（預設 sessionStorage），伺服器完全不知道它存在。
        // cgRenderState 是本次渲染的命名空間，換掉節點後下一次渲染讀到的是同一份。
        var state = window.cgRenderState || window.cgState.scope('fragment');
        var seen = state.update('renders', function (n) { return (n || 0) + 1; })
            ? state.get('renders')
            : '(存不進去)';

        var stateProbe = root.querySelector('#{{ $uid }} [data-role="state-probe"]');

        if (stateProbe) {
            stateProbe.textContent = '這個位置累計渲染 ' + seen + ' 次（狀態存活於 '
                + window.cgState.driver + '，重新整理後仍在）';
            stateProbe.style.color = '#15803d';
        }
    })();
</script>
