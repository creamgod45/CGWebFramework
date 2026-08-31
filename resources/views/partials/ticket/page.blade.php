@php
    $withMenu = ($standalone ?? false) && session('menu_enable', true);
@endphp
@if($withMenu)
    @include('components.layout.menu-bar')
@endif

{{-- 整頁模式：這是最外層，自己掛實例與物件邊界 --}}
<div class="ticket-page"
     @linker('ticket')
     @renderObject('ticketDetail', ['render', 'state:read', 'state:write'])>
    @include('partials.ticket.detail', ['ticket' => $ticket, 'standalone' => true])
</div>
