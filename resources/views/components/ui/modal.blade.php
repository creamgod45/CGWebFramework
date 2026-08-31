@props([
    // 狀態 key。開關記在這裡，也是這個視窗的識別
    'name',
    // center（中心彈出）／left／right（側邊抽屜）
    'variant' => 'center',
    'title' => null,
    // 遮罩與 Esc 不關閉。表單走到一半、送出中的視窗用
    'static' => false,
    // 開啟時要聚焦誰（選擇器）。省略就是面板裡第一個可聚焦的元素
    'focus' => null,
])
@php
    /**
     * 彈出視窗的外殼。
     *
     * 三件事要一起才成立，所以包成元件而不是讓每頁自己拼：
     *   遮罩（可點擊關閉）／面板（焦點落腳處）／關閉鈕。
     *
     * 開關不發請求 —— @modalOpen 展開成 data-state-set，純客戶端狀態。
     * 內容要嘛直接寫在 slot 裡（伺服器渲染時就在了），要嘛由觸發鈕上的
     * @renderBlade 指到 .cg-modal-body 的 id。**不需要 linker**：
     * 顯示一段 HTML 是 renderBlade 的事。
     *
     * 這個元件要放在允許 state:read / state:write 的 @renderObject 裡面，
     * 而且要跟觸發鈕在**同一個**物件 —— key 是照命名空間解析的。
     */
    $titleId = filled($title) ? 'cg-modal-title-'.\Illuminate\Support\Str::slug($name) : null;

    $options = array_filter([
        'static' => (bool) $static,
        'focus' => $focus,
        'labelledby' => $titleId,
    ]);
@endphp
<div {{ $attributes->class(['cg-modal', 'cg-modal--'.$variant]) }}
     @modal($name, $variant, $options)>

    {{-- 遮罩自己就是關閉鈕。點在面板裡冒泡上來的不算（見 modal.js） --}}
    <div class="cg-modal-backdrop" data-modal-dismiss></div>

    {{-- tabindex：視窗裡可能一顆按鈕都沒有（純檢視的抽屜），
         焦點要有地方去，否則 Tab 會直接跑回背景的頁面 --}}
    <div class="cg-modal-panel" tabindex="-1">
        <header class="cg-modal-head">
            @if($titleId)
                <h2 class="cg-modal-title" id="{{ $titleId }}">{{ $title }}</h2>
            @else
                <span></span>
            @endif

            <button type="button" class="cg-modal-close"
                    @modalClose($name)
                    aria-label="@lang('view.modal.close')">&times;</button>
        </header>

        <div class="cg-modal-body">{{ $slot }}</div>

        @isset($footer)
            <footer class="cg-modal-foot">{{ $footer }}</footer>
        @endisset
    </div>
</div>
