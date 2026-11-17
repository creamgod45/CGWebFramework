@php
    use App\Http\Controllers\NoteController;

    /**
     * 新增 / 編輯表單。$note 有值就是編輯。
     *
     * 這一塊是自己的 render-blade 物件，名稱帶上筆記 id ——
     * 換到另一篇時命名空間跟著換，上一篇的草稿不會流到這一篇。
     * 新增用固定的 noteForm:new。
     */
    $notebooks = $notebooks ?? collect();
    $editing = isset($note) && $note !== null;
    $object = 'noteForm:'.($editing ? $note->id : 'new');
    $action = $editing ? route('note.update', $note) : route('note.create');
    $tagText = $editing ? $note->tags->pluck('name')->implode(', ') : '';
@endphp

<form class="note-form"
      method="post"
      action="{{ $action }}"
      @renderObject($object, ['render', 'state:read', 'state:write'])>
    @csrf

    {{--
        用 {{ __() }} 而不是 @lang()：@lang 直接 echo 翻譯結果，替換進去的
        :title 是使用者輸入的標題，不逃逸就是儲存型 XSS。
        customer/form.blade.php 也是這樣寫的，照抄那邊才對。
    --}}
    <h2 class="note-form-title">
        {{ $editing ? __('note.mode.edit', ['title' => $note->title]) : __('note.mode.create') }}
    </h2>

    {{--
        欄位一律帶 value：沒有 JS 也要能用。
        data-state-bind 只是「重新渲染時把使用者打到一半的內容接回去」，
        不是資料來源 —— 送出的仍然是欄位本身的值。
    --}}
    <label class="note-field">
        @lang('note.field.title')
        <input type="text" name="title" maxlength="128" required
               data-state-bind="title"
               value="{{ old('title', $editing ? $note->title : '') }}">
        @error('title') <span class="form-input-error">{{ $message }}</span> @enderror
    </label>

    <label class="note-field">
        @lang('note.field.notebook')
        <select name="notebook_id" data-state-bind="notebookId">
            <option value="">@lang('note.field.no_notebook')</option>
            @foreach($notebooks as $notebook)
                <option value="{{ $notebook->id }}"
                    @selected(old('notebook_id', $editing ? $note->notebook_id : null) == $notebook->id)>
                    {{ $notebook->name }}
                </option>
            @endforeach
        </select>
        @error('notebook_id') <span class="form-input-error">{{ $message }}</span> @enderror
    </label>

    <label class="note-field">
        @lang('note.field.body')
        {{-- 兩層共存：綁定負責記住內容，事件負責算字數（衍生值） --}}
        <textarea name="body" rows="6" maxlength="16000"
                  data-state-bind="body"
                  data-cg-event="noteCount" data-cg-on="input">{{ old('body', $editing ? $note->body : '') }}</textarea>
        @error('body') <span class="form-input-error">{{ $message }}</span> @enderror
    </label>

    <label class="note-field">
        @lang('note.field.tags')
        <input type="text" name="tags" data-state-bind="tags"
               placeholder="@lang('note.field.tags_hint')"
               value="{{ old('tags', $tagText) }}">
        @error('tags') <span class="form-input-error">{{ $message }}</span> @enderror
    </label>

    <label class="note-field is-inline">
        <input type="checkbox" name="pinned" value="1" data-state-bind="pinned"
               @checked(old('pinned', $editing ? $note->pinned : false))>
        @lang('note.field.pinned')
    </label>

    {{-- 字數是衍生值，綁定層算不出來，由 noteCount 事件寫進 state --}}
    <p class="note-form-count">
        @lang('note.count_prefix')<span data-state-text="bodyCount">0</span>@lang('note.count_suffix')
    </p>

    <div class="note-form-actions">
        <button type="submit" class="form-input-button fit">@lang('note.save')</button>

        @if($editing)
            <button type="button" class="form-input-button fit"
                    @cgEvent('noteReset')>@lang('note.cancel')</button>
        @endif
    </div>
</form>

<script>
    (function () {
        // 字數統計要在片段插入後先算一次。這是 inline script 唯一做得到的事：
        // 它拿不到狀態，只能改自己這段 DOM。真正的同步靠 noteCount 事件。
        var root = window.cgRenderRoot || document;
        var area = root.querySelector('.note-form textarea[name="body"]');
        var out = root.querySelector('.note-form-count [data-state-text="bodyCount"]');

        if (area && out) {
            out.textContent = String(area.value.length);
        }
    })();
</script>
