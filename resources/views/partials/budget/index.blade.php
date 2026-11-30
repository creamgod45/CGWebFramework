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

<div class="budget-page"
     @linker('budget')
     @renderObject('budgetForm', ['render', 'state:read', 'state:write'])>
    <header class="budget-header">
        <h1 class="budget-title">@lang('budget.index')</h1>
        <p class="budget-subtitle">每月預算與實際支出，超過臨界點會在圖表上標示</p>
    </header>

    <section class="budget-section" aria-label="預算概況">
        @include('partials.budget.dashboard.realtime')
    </section>

    <div class="budget-layout">
        <section class="budget-card budget-card--form" aria-labelledby="budget-create-title">
            <h2 class="budget-card-title" id="budget-create-title">新增預算</h2>
            @include('partials.budget.form')
        </section>

        <section id="budget-table"
                 class="budget-card budget-card--list"
                 aria-label="預算列表"
                 @renderObject(\App\Http\LinkerComponents\BudgetLinker::SCOPE, ['render', 'state:read', 'state:write'])>
            @include('partials.budget.table')
        </section>
    </div>
</div>
