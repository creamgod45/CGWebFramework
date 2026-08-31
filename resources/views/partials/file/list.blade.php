@php
    use App\Http\Controllers\UploadController;

    /**
     * 檔案列表。兩個入口共用：
     *   1. pages/file/index.blade.php     —— 正常導頁
     *   2. renderCallSafely(mode=list)    —— render-blade 的 page 模式
     *
     * $files 由 UploadViewComposer 提供（AppServiceProvider 兩個 view 都有註冊）。
     */
    $standalone = $standalone ?? false;
    $withMenu = $standalone && session('menu_enable', true);
@endphp
@if($withMenu)
    @include('components.layout.menu-bar')
@endif

<div class="file-page">

    <div id="file-form-host" data-render-name="{{ UploadController::class }}">
        @include('partials.file.form')
    </div>

    <section class="file-list">
        <h2 class="file-list-title">
            @lang('file.list', ['count' => $files->total()])
        </h2>

        @forelse($files as $file)
            <article class="file-card" data-file-row="{{ $file->id }}">
                <div class="file-card-icon" data-type="{{ $file->type }}">
                    @if($file->type === 'image' && $file->url)
                        <img src="{{ $file->url }}" alt="">
                    @else
                        <span>{{ Str::upper($file->extension ?: '?') }}</span>
                    @endif
                </div>

                <div class="file-card-body">
                    <p class="file-card-name">{{ $file->original_name }}</p>
                    <p class="file-card-meta">
                        {{ $file->human_size }} · {{ $file->mime_type }}
                    </p>
                    <p class="file-card-meta">
                        {{ $file->created_at?->format('Y-m-d H:i') }}
                    </p>
                </div>

                <div class="file-card-actions">
                    {{-- 保留 href：中鍵開新分頁、無 JS 時都走正常導頁 --}}
                    <a class="form-input-button fit"
                       href="{{ route('file.view', $file) }}"
                       @cgEvent('fileView', [
                           'render-name' => UploadController::class,
                           'params' => ['id' => $file->id],
                       ])>
                        @lang('file.view')
                    </a>

                    <button type="button"
                            class="form-input-button fit"
                            @cgEvent('fileEdit', ['params' => ['id' => $file->id]])>
                        @lang('file.edit')
                    </button>

                    <button type="button"
                            class="form-input-button fit"
                            @cgEvent('fileDelete', [
                                'name' => $file->original_name,
                                'notify-target' => '#file-form-host',
                                'url' => route('file.delete', $file),
                            ])>
                        @lang('file.delete')
                    </button>
                </div>
            </article>
        @empty
            <p class="file-empty">@lang('file.empty')</p>
        @endforelse

        {{-- 沒有接管：檔案清單的注入點就是這一塊本身，往自己身上重畫會長出
             第二個自己。連結的基準網址還是對的（模板用 MenuContext），
             點下去走一般導頁 --}}
        {{ $files->links('components.pagination.render-blade') }}
    </section>
</div>
