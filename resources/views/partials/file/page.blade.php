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
    {{-- 明細本身再由 renderBladeAuto 取一次；page 插入後 activate() 會掃到它 --}}
    <div id="file-detail-host"
         class="file-detail-host"
         @renderAuto(UploadController::class, 'components', ['id' => $file->id, 'mode' => 'detail'])>
        <div class="customer-detail-skeleton" aria-hidden="true">
            <span></span><span></span><span></span>
        </div>
    </div>

    <noscript>
        <p class="file-empty">
            @lang('file.noscript')
            <a href="{{ route('file.index') }}">@lang('file.back')</a>
        </p>
    </noscript>
</div>
