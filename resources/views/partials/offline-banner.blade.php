{{--
    全站離線提示。resources/js/linker/connectivity.js 只切 hidden，文字在這裡（語系檔）——
    提示內容不從伺服器回應或錯誤物件拿。

    role="status" + aria-live：螢幕閱讀器在出現時念一次，不搶焦點。
    開頁先 hidden，JS 判斷離線才打開；沒有 JS 時不會誤亮。
--}}
<div class="cg-offline-banner" data-cg-offline-banner role="status" aria-live="polite" hidden>
    <span class="cg-offline-dot" aria-hidden="true"></span>
    <span>@lang('linker.offline')</span>
</div>
