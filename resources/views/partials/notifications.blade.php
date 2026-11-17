@php
    use App\Support\Notify;

    // 伺服器端 toast()/callout() flash 進 session 的通知，這裡取出交給 JS 播放
    $queue = Notify::pull();
@endphp
@if($queue !== [])
    <script>
        // notify.js 由 app.js 匯入，DOMContentLoaded 之後才存在
        window.addEventListener('DOMContentLoaded', function () {
            window.notify.replay(@json($queue, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE));
        });
    </script>
@endif
