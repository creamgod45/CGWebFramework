@php
    /**
     * 開單精靈的入口。兩個版本共用同一個 mode=form 的渲染路徑，
     * 差別只在 variant：
     *
     *   server —— 每一步呼叫 TicketLinker::next()，草稿與進度在伺服器
     *   local  —— 步驟切換純客戶端，送出時一次 quickSubmit()
     *
     * 白名單而不是直接拼字串：variant 來自 render-blade 的 params，
     * 那是前端送的。認不得就走伺服器版（比較嚴的那一個）。
     */
    $variant = ($variant ?? 'server') === 'local' ? 'local' : 'server';
@endphp
@include('partials.ticket.wizard-'.$variant)
