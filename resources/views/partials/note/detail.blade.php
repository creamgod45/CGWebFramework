@php
    use App\Http\Controllers\NoteController;
@endphp
{{--
    單篇明細。沒有自己的 @renderObject —— 它被插進列表容器內，
    往上找到的就是 noteList，權限與命名空間都沿用。
--}}
<article class="note-detail">
    <h2 class="note-detail-title">{{ $note->title }}</h2>

    <p class="note-detail-meta">
        @if($note->notebook)
            <span class="note-chip is-{{ $note->notebook->color }}">{{ $note->notebook->name }}</span>
        @endif
        @foreach($note->tags as $tag)
            <span class="note-chip">#{{ $tag->name }}</span>
        @endforeach
        <span>@lang('note.updated_at', ['date' => $note->updated_at?->format('Y-m-d H:i')])</span>
    </p>

    {{--
        內容逃逸後才換行。順序不能顛倒：nl2br(e($x)) 是安全的，
        e(nl2br($x)) 會把剛插入的 <br> 一起逃掉，顯示成文字。
    --}}
    <div class="note-detail-body">{!! nl2br(e($note->body ?? '')) !!}</div>

    <div class="note-detail-actions">
        <button type="button" class="form-input-button fit"
                @cgEvent('noteEdit', ['params' => ['id' => $note->id]])>@lang('note.edit')</button>

        <a class="form-input-button fit" href="{{ route('note.index') }}"
           @renderBlade(NoteController::class, 'page', ['mode' => 'list'])>@lang('note.back')</a>
    </div>
</article>
