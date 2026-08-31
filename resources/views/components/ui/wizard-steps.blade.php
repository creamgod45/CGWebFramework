@props([
    // [['label' => '產品與分類', 'hint' => '選好受影響的範圍'], …]
    'steps',
    // 目前在看第幾張卡片（純前端）
    'stateKey' => 'step',
    // 伺服器驗過、已經解鎖到第幾步
    'reachedKey' => 'maxStep',
])
@php
    /**
     * 步驟卡片的頁首。
     *
     * 三種狀態全部由客戶端狀態算，**一顆按鈕都不會發請求**：
     *   is-current  step = n     現在這一張
     *   is-done     maxStep > n  伺服器驗過了，打勾
     *   is-past     step > n     在現在這一張的前面，可以按回去
     *
     * 為什麼「可以按」看的是 step 而不是 maxStep：
     *   頁首只准往回走。往前一定要按「下一步」，那一步的欄位才會重新送去
     *   伺服器驗過並蓋回 draft。如果頁首可以直接跳到後面的步驟，使用者
     *   回頭改了第 1 步卻沒按「下一步」就跳到確認頁，畫面上是新值、
     *   存進去的卻是舊值 —— 而且不會有任何錯誤訊息。
     *
     * 停用是 CSS 做的（pointer-events），不是安全機制。真正的把關在
     * 伺服器：TicketLinker::next() 只收 step <= maxStep。
     */
@endphp
<ol {{ $attributes->class(['cg-wizard-steps']) }}>
    @foreach($steps as $index => $step)
        @php $number = $index + 1; @endphp
        <li class="cg-wizard-step"
            data-state-is-class="{{ $stateKey }}={{ $number }}:is-current;
                                 {{ $reachedKey }}>{{ $number }}:is-done;
                                 {{ $stateKey }}>{{ $number }}:is-past">

            <button type="button" class="cg-wizard-step-button"
                    data-state-set="{{ $stateKey }}={{ $number }}">
                <span class="cg-wizard-step-mark" aria-hidden="true">{{ $number }}</span>

                <span class="cg-wizard-step-text">
                    <span class="cg-wizard-step-label">{{ $step['label'] }}</span>
                    @if(! empty($step['hint']))
                        <span class="cg-wizard-step-hint">{{ $step['hint'] }}</span>
                    @endif
                </span>
            </button>
        </li>
    @endforeach
</ol>
