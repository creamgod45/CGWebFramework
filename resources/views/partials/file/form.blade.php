@php
    /**
     * 檔案表單。兩種狀態：
     *   $file === null  —— 上傳新檔（FileDrop 直接建立資料列，不經過這個 form 的 action）
     *   $file 有值      —— 編輯顯示名稱
     *
     * 為什麼上傳不走表單送出：FileDrop 的 /file-drop/complete 已經把檔案
     * 寫進資料表了。再讓表單送一次只會製造「同一份資料兩條建立路徑」。
     */
    $file = $file ?? null;
    $editing = $file !== null;
@endphp
<form id="file-form"
      class="file-form"
      method="POST"
      action="{{ $editing ? route('file.update', $file) : route('file.index') }}"
      data-file-id="{{ $editing ? $file->id : '' }}">
    @csrf
    @include('partials.form-errors')

    <p class="file-form-mode">
        {{ $editing ? __('file.mode.edit', ['name' => $file->original_name]) : __('file.mode.create') }}
    </p>

    @if($editing)
        <x-forms.input-text name="original_name" :value="old('original_name', $file->original_name)">
            @lang('file.fields.name')
        </x-forms.input-text>

        {{-- 實際存檔名是隨機字串，只讀 --}}
        <x-forms.input-text name="filename" :value="$file->filename" disabled readonly>
            @lang('file.fields.stored')
        </x-forms.input-text>

        <div class="form-input-grid">
            <x-forms.submit type="full" event="fileSave">@lang('file.save')</x-forms.submit>
            <x-forms.submit type="full" event="fileReset">@lang('file.cancel')</x-forms.submit>
        </div>
    @else
        <div class="form-input-grid">
            <label>@lang('file.upload')</label>
            <div>
                {{--
                    上傳完成後 allDone 直接重整 —— 資料列已經建立，
                    重整是讓列表反映結果最省事也最不會走鐘的做法。
                --}}
                @fileDrop('uploaded', fn ($d) => $d
                    ->multiple(10)
                    ->layout(\App\Enums\FileDropLayout::GRID)
                    ->dropzone('auto')
                    ->auto()
                    ->maxSize('1000MB')
                    ->chunk('2MB')
                    ->thumbnail(120, 120, 'cover')
                    ->guard('pending')
                    ->on('allDone', 'if (detail.items.some(i => i.status === "done")) window.location.reload()'))
            </div>
        </div>
    @endif
</form>
