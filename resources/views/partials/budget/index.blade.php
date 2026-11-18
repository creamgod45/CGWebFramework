@props([
    'params' => [],
    'mode' => 'default',
    'menu' => true,
    'standalone' => false
])
@php
    $withMenu = $standalone && session('menu_enable', true);
@endphp
@if($menu)
    @include('components.layout.menu-bar')
@elseif ($withMenu)
    @include('components.layout.menu-bar')
@endif

<div class="budget-page">
    你好 budget 準備中
    @include('partials.budget.dashboard.realtime')
    @include('partials.budget.form')
</div>