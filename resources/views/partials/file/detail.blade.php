@php
    use App\Http\Controllers\UploadController;

    /**
     * 檔案明細。兩個入口共用：獨立頁面與 render-blade 的 mode=detail。
     */
    $missing = ! $file->exists();
@endphp
<article class="file-detail">
    <header class="file-detail-head">
        <div class="file-card-icon" data-type="{{ $file->type }}">
            @if($file->type === 'image' && ! $missing)
                <img src="{{ $file->url }}" alt="{{ $file->original_name }}">
            @else
                <span>{{ Str::upper($file->extension ?: '?') }}</span>
            @endif
        </div>

        <div class="file-detail-heading">
            <h1 class="file-detail-name">{{ $file->original_name }}</h1>
            <p class="file-detail-sub">
                @lang('file.uploaded_at', ['date' => $file->created_at?->format('Y-m-d H:i')])
            </p>
        </div>
    </header>

    {{-- 資料列在但磁碟上檔案不見了，要明講而不是給一個壞掉的連結 --}}
    @if($missing)
        @include('partials.notify.notification', [
            'payload' => \App\Support\Notify::callout(
                __('file.missing'),
                fn ($c) => $c->danger()->stay()
            ),
        ])
    @endif

    {{-- 預覽：圖片 / 影片 / 音訊各自用原生元素，其餘只給下載 --}}
    @unless($missing)
        <div class="file-detail-preview">
            @switch($file->type)
                @case('image')
                    <img src="{{ $file->url }}" alt="{{ $file->original_name }}">
                    @break
                @case('video')
                    <video src="{{ $file->url }}" controls preload="metadata"></video>
                    @break
                @case('audio')
                    <audio src="{{ $file->url }}" controls preload="metadata"></audio>
                    @break
                @default
                    <p class="file-detail-nopreview">@lang('file.no_preview')</p>
            @endswitch
        </div>
    @endunless

    <dl class="file-detail-fields">
        @foreach([
            'name' => $file->original_name,
            'stored' => $file->filename,
            'type' => $file->type,
            'mime' => $file->mime_type,
            'size' => $file->human_size,
            'disk' => $file->disk,
        ] as $key => $value)
            <div class="file-detail-row">
                <dt>@lang('file.fields.'.$key)</dt>
                <dd>{{ filled($value) ? $value : '—' }}</dd>
            </div>
        @endforeach
    </dl>

    <footer class="file-detail-actions">
        <a class="form-input-button fit"
           href="{{ route('file.index') }}"
           @cgEvent('fileIndex', ['render-name' => UploadController::class])>
            @lang('file.back')
        </a>

        @unless($missing)
            {{-- download 屬性讓瀏覽器用顯示名稱存檔，而不是磁碟上的亂碼檔名 --}}
            <a class="form-input-button fit"
               href="{{ $file->url }}"
               download="{{ $file->original_name }}">
                @lang('file.download')
            </a>
        @endunless

        <button type="button"
                class="form-input-button fit"
                @cgEvent('fileDelete', [
                    'name' => $file->original_name,
                    'notify-target' => '.file-detail-actions',
                    'url' => route('file.delete', $file),
                ])>
            @lang('file.delete')
        </button>
    </footer>
</article>
