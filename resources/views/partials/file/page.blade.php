@php
    use App\Http\Controllers\UploadController;

    /**
     * 檔案明細的 body 內容。page 模式會整個換掉 document.body，
     * 所以 standalone 時要自帶選單；正常導頁時 layout 已經渲染過，不能重複。
     *
     * 不能讀 $menuEnable —— 那是 MenuViewComposer 給 layout 的變數，
     * 片段被 render-blade 單獨渲染時不存在。
     */
    $standalone = $standalone ?? false;
    $withMenu = $standalone && session('menu_enable', true);
@endphp
@if($withMenu)
    @include('components.layout.menu-bar')
@endif

<div class="file-page">
    {{--
        明細在伺服器端就地渲染。

        原本是 @renderAuto：瀏覽器收到佔位符之後再發第二趟請求拿內容。
        但 controller 與 params 在渲染這一層就已經知道了，那趟 RTT 是白付的
        —— 量測過，兩趟 gzip 後合計約 1.3KB，省的不是位元組而是往返。

        骨架動畫跟著移除：內容一開始就在，沒有載入狀態可顯示。
        真正需要延遲載入的情境（很重、而且不一定會被看到）才用 @renderAuto。
    --}}
    <div id="file-detail-host" class="file-detail-host">
        @renderInline(UploadController::class, ['id' => $file->id, 'mode' => 'detail'])
    </div>

    <noscript>
        <p class="file-empty">
            @lang('file.noscript')
            <a href="{{ route('file.index') }}">@lang('file.back')</a>
        </p>
    </noscript>
</div>
