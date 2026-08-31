@php
    use App\Http\Controllers\NoteController;

    /**
     * 筆記列表的外殼。兩個入口共用：
     *   1. pages/note/index.blade.php   —— 正常導頁
     *   2. renderCallSafely(mode=list)  —— render-blade 的 page 模式
     *
     * $notes / $notebooks / $noteFilters 由 NoteViewComposer 提供。
     *
     * $standalone 由 controller 依「這次是不是 page 模式」決定，不是寫死 ——
     * components 模式下自帶選單的話，會在元件裡面長出一整頁。
     */
    $standalone = $standalone ?? false;
    $withMenu = $standalone && session('menu_enable', true);
@endphp
@if($withMenu)
    @include('components.layout.menu-bar')
@endif

{{--
    整個列表區是一個 render-blade 物件。

    這個 div 沒有 id：重新渲染的目標是它裡面的 #note-list-results，
    不是它自己。根節點如果同時是「物件」又是「注入點」，重渲染就會在
    自己裡面再長一份自己，id 也會重複。

    初值從伺服器帶下來；data-state-init 只在 key 不存在時寫入，
    所以重新渲染不會蓋掉使用者已經改過的篩選條件。
--}}
<div class="note-page"
     @renderObject('noteList', ['render', 'state:read', 'state:write'])
     data-state-init="{{ json_encode([
         'keyword' => $noteFilters['keyword'] ?? '',
         'archived' => (bool) ($noteFilters['archived'] ?? false),
         'notebook' => (int) ($noteFilters['notebook'] ?? 0),
         'compact' => false,
     ], JSON_UNESCAPED_UNICODE) }}">

    <div id="note-form-host" data-render-name="{{ NoteController::class }}">
        @include('partials.note.form', ['note' => null, 'notebooks' => $notebooks])
    </div>

    <section class="note-filters">
        {{--
            篩選欄不會被重新渲染，所以打字時焦點不會掉。
            三個控制項都只寫進狀態，真正去要資料的是 noteFilter 事件 ——
            綁定層不會自己發請求：每打一個字就打一次伺服器會把一次性
            token 池（16 個）吃光，然後開始回 419。
        --}}
        <label>
            @lang('note.filter.keyword')
            <input type="search" data-state-bind="keyword"
                   data-cg-event="noteFilter" data-cg-on="input"
                   placeholder="@lang('note.filter.keyword_hint')">
        </label>

        <label>
            @lang('note.filter.notebook')
            <select data-state-bind="notebook" data-cg-event="noteFilter" data-cg-on="change">
                <option value="0">@lang('note.filter.all_notebooks')</option>
                @foreach($notebooks as $notebook)
                    <option value="{{ $notebook->id }}">{{ $notebook->name }}</option>
                @endforeach
            </select>
        </label>

        <label>
            <input type="checkbox" data-state-bind="archived"
                   data-cg-event="noteFilter" data-cg-on="change">
            @lang('note.filter.archived')
        </label>

        {{-- 純顯示切換，不需要回伺服器 --}}
        <button type="button" class="form-input-button fit" data-state-toggle="compact">
            @lang('note.filter.compact')
        </button>

        <p class="note-filter-hint" data-state-show="keyword">
            @lang('note.filter.searching')「<span data-state-text="keyword"></span>」
        </p>
    </section>

    {{-- 重新渲染的注入點。只有這一塊會被換掉 --}}
    <div id="note-list-results">
        @include('partials.note.results')
    </div>
</div>
