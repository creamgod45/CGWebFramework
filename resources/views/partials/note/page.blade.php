@php
    // 整頁模式：片段自己帶選單。$standalone 由 controller 傳入
    $withMenu = ($standalone ?? false) && session('menu_enable', true);
@endphp
@if($withMenu)
    @include('components.layout.menu-bar')
@endif

{{-- 整頁模式下這是最外層，需要自己宣告物件 --}}
<div class="note-page" @renderObject('noteDetail', ['render', 'state:read', 'state:write'])>
    @include('partials.note.detail', ['note' => $note])
</div>
