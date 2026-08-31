@php
    use App\Http\Controllers\NoteController;

    /**
     * 只有結果清單。單獨存在的理由：
     *
     * 篩選條件改變時只換這一塊，不動篩選欄 —— 否則搜尋框會在使用者打字
     * 打到一半被換掉，焦點與游標位置一起消失（狀態接得回來，焦點接不回來）。
     *
     * 也因為只換這一塊，不會出現「列表 partial 在自己裡面再長一份自己」。
     */
@endphp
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
                        {{ $note->isArchived() ? __('note.unarchive') : __('note.archive_action') }}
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

    {{-- 換頁只換這一塊：href 保留真實網址（中鍵、無 JS 照樣能用），
         有 JS 時由 renderBlade 接管 —— 所以精簡模式那種純前端狀態不再歸零。
         篩選條件跟著 query string 走，兩條路徑都知道要篩什麼 --}}
    {{ $notes->links('components.pagination.render-blade', [
        'render' => NoteController::class,
        'params' => ['mode' => 'results'],
        'target' => '#note-list-results',
    ]) }}
</section>
