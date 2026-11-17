@php
    /**
     * 附件清單。明細與表單共用。
     *
     * 預覽依 mime 前綴決定：圖片直接顯示、影音給播放器、其餘只給下載連結。
     * 檔名一律 {{ }} 逃逸 —— original_name 是使用者上傳時給的字串。
     *
     * 網址走 File 的 url accessor（Storage facade），磁碟換成 S3 也不用改這裡。
     * 注意：public disk 的網址就是公開的，拿到連結的人都下載得到 ——
     * 這是既有的檔案模組行為，不是這個片段引入的。要私有就得改成
     * 簽章網址或走 controller 代理。
     *
     * @var \Illuminate\Support\Collection $files
     */
    $files = $files ?? collect();
@endphp
@if($files->isNotEmpty())
    <ul class="issue-attachments">
        @foreach($files as $file)
            @php
                $mime = (string) $file->mime_type;
                $url = $file->url;
            @endphp
            <li class="issue-attachment">
                @if($url && str_starts_with($mime, 'image/'))
                    <a href="{{ $url }}" target="_blank" rel="noopener">
                        <img src="{{ $url }}" alt="{{ $file->original_name }}" loading="lazy">
                    </a>
                @elseif($url && str_starts_with($mime, 'video/'))
                    <video src="{{ $url }}" controls preload="metadata"></video>
                @elseif($url && str_starts_with($mime, 'audio/'))
                    <audio src="{{ $url }}" controls preload="metadata"></audio>
                @endif

                <span class="issue-attachment-meta">
                    @if($url)
                        {{-- download 讓瀏覽器存成原始檔名，而不是隨機的儲存檔名 --}}
                        <a href="{{ $url }}" target="_blank" rel="noopener"
                           download="{{ $file->original_name }}">{{ $file->original_name }}</a>
                    @else
                        {{ $file->original_name }}
                    @endif

                    <small>{{ $file->human_size }}｜{{ $mime }}</small>
                </span>
            </li>
        @endforeach
    </ul>
@endif
