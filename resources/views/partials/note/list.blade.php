@php
    use App\Http\Controllers\NoteController;

    /**
     * 筆記列表。兩個入口共用：
     *   1. pages/note/index.blade.php  —— 正常導頁
     *   2. renderCallSafely(mode=list) —— render-blade 的 page 模式
     *
     * $notes / $notebooks / $noteFilters 由 NoteViewComposer 提供。
     */
    $standalone = $standalone ?? false;
    $withMenu = $standalone && session('menu_enable', true);
@endphp
@if($withMenu)
    @include('components.layout.menu-bar')
@endif

{{--
    整個列表區是一個 render-blade 物件。
    名稱固定字串就好 —— 一頁只有一份列表，不需要動態命名空間。

    初值從伺服器帶下來：篩選條件是伺服器算出來的真相，
    重新渲染時 data-state-init 不會蓋掉使用者已經改過的值。
--}}
<div class="note-page"
     id="note-list-host"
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
            篩選欄。三個控制項都只寫進狀態，真正去要資料的是 noteFilter 事件 ——
            綁定層不會自己發請求，這是刻意的：每打一個字就打一次伺服器
            會把一次性 token 池（16 個）吃光，然後開始回 419。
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

    <section class="note-list" data-state-class="compact:is-compact">
        <h2 class="note-list-title">
            @lang('note.list', ['count' => $notes->total()])
        </h2>

        @forelse($notes as $note)
            <article class="note-card @if($note->pinned) is-pinned @endif" data-note-row="{{ $note->id }}">
                <div class="note-card-body">
                    <p class="note-card-title">
                        @if($note->pinned)<span aria-hidden="true">📌</span>@endif
                        {{ $note->title }}
                    </p>

                    {{-- 摘要一律逃逸輸出。要支援 Markdown 就得在伺服器端轉並過濾，
                         絕不能在這裡改成 {!! !!} --}}
                    <p class="note-card-excerpt">{{ $note->excerpt() }}</p>

                    <p class="note-card-meta">
                        @if($note->notebook)
                            <span class="note-chip is-{{ $note->notebook->color }}">{{ $note->notebook->name }}</span>
                        @endif
                        @foreach($note->tags as $tag)
                            <span class="note-chip">#{{ $tag->name }}</span>
                        @endforeach
                        <span>@lang('note.updated_at', ['date' => $note->updated_at?->format('Y-m-d H:i')])</span>
                        @if($note->isArchived())
                            <span class="note-chip is-archived">@lang('note.archived_badge')</span>
                        @endif
                    </p>
                </div>

                <div class="note-card-actions">
                    {{-- 保留 href：中鍵開新分頁、無 JS 時走正常導頁 --}}
                    <a class="form-input-button fit"
                       href="{{ route('note.view', $note) }}"
                       @renderBlade(NoteController::class, 'page', ['id' => $note->id, 'mode' => 'page'])>
                        @lang('note.view')
                    </a>

                    <button type="button" class="form-input-button fit"
                            @cgEvent('noteEdit', ['params' => ['id' => $note->id]])>
                        @lang('note.edit')
                    </button>

                    <form method="post" action="{{ route('note.archive', $note) }}">
                        @csrf
                        <button type="submit" class="form-input-button fit">
                            @lang($note->isArchived() ? 'note.unarchive' : 'note.archive_action')
                        </button>
                    </form>

                    <button type="button" class="form-input-button fit"
                            @cgEvent('noteDelete', [
                                'url' => route('note.delete', $note),
                                'title' => $note->title,
                                'notify-target' => '#note-form-host',
                            ])>
                        @lang('note.delete')
                    </button>
                </div>
            </article>
        @empty
            <p class="note-empty">@lang('note.empty')</p>
        @endforelse

        {{ $notes->links() }}
    </section>
</div>
