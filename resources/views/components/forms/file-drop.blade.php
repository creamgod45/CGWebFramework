@php
    use App\Enums\FileDropLayout;
    use App\Support\FileDrop\FileDropBuilder;

    /**
     * FileDrop 上傳元件。
     *
     *   <x-forms.file-drop name="attachments" :config="fn ($d) => $d->multiple(5)->grid()" />
     *   <x-forms.file-drop name="avatar" :builder="$builder" />
     *
     * 設定不經過 window：序列化成 <script type="application/json">，
     * JS 從自己的容器內讀取。多個實例互不干擾。
     */
    $builder = $builder ?? FileDropBuilder::make(
        $attributes->get('name', 'files'),
        $config ?? null,
    );

    $settings = $builder->toArray();
    $layout = FileDropLayout::coerce($settings['layout']);
    $id = $settings['id'];
@endphp
<div class="cg-filedrop {{ $layout->cssClass() }}"
     id="{{ $id }}"
     data-filedrop
     @class(['cg-filedrop--static' => ! $settings['animate']])>

    {{-- 設定以 JSON 傳遞。type 不是 text/javascript，瀏覽器不會執行它 --}}
    <script type="application/json" data-filedrop-config>@json($settings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)</script>

    {{-- 已完成的檔案 id 會被寫進這裡，隨表單一起送出 --}}
    <div data-filedrop-inputs hidden></div>

    {{--
        file input 一定要存在，即使不顯示拖放區 —— 它是唯一開得了檔案挑選器的東西。
        所以放在 zone 外面，兩種情況共用。
    --}}
    <input type="file"
           class="cg-filedrop-input"
           data-filedrop-file
           @if($settings['multiple']) multiple @endif
           @if($settings['accept']) accept="{{ implode(',', $settings['accept']) }}" @endif
           hidden>

    @if($settings['dropzone'] !== false)
        {{-- dropzone='auto' 時由 JS 依佇列數量切換 hidden --}}
        <div class="cg-filedrop-zone" data-filedrop-zone tabindex="0" role="button"
             aria-describedby="{{ $id }}-hint">
            <svg class="cg-filedrop-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="1.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round"
                      d="M12 16V4m0 0L8 8m4-4 4 4M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>
            </svg>

            <p class="cg-filedrop-hint" id="{{ $id }}-hint">
                @lang('filedrop.drop')
                <button type="button" class="cg-filedrop-browse" data-filedrop-browse>
                    @lang('filedrop.browse')
                </button>
            </p>
        </div>
    @endif

    @if($layout->needsHeader())
        <div class="cg-filedrop-head" aria-hidden="true">
            <span>@lang('filedrop.columns.name')</span>
            <span>@lang('filedrop.columns.size')</span>
            <span>@lang('filedrop.columns.status')</span>
            <span>@lang('filedrop.columns.actions')</span>
        </div>
    @endif

    {{-- 元件層級的提示：超量、格式不符等不屬於單一檔案的訊息 --}}
    <p class="cg-filedrop-notice" data-filedrop-notice role="status" aria-live="polite" hidden></p>

    <div class="cg-filedrop-list" data-filedrop-list role="list">
        <p class="cg-filedrop-empty" data-filedrop-empty>@lang('filedrop.empty')</p>
    </div>

    <div class="cg-filedrop-foot">
        <span class="cg-filedrop-queue" data-filedrop-queue aria-live="polite"></span>

        {{--
            備援選檔入口。永遠渲染，由 JS 在拖放區可見時隱藏 ——
            dropzone 設 false 或 'auto' 收起之後，這裡是唯一的入口，
            少了它使用者就沒辦法再加檔案。
        --}}
        <button type="button" class="form-input-button fit"
                data-filedrop-browse data-filedrop-browse-fallback hidden>
            @lang('filedrop.browse')
        </button>

        @if($settings['behavior'] === 'manual')
            <button type="button" class="form-input-button fit" data-filedrop-start hidden>
                @lang('filedrop.upload')
            </button>
        @endif
    </div>
    {{--
        自訂版型的樣板；JS 會用它取代預設的項目 HTML。

        這裡刻意不轉義 —— 樣板本來就是 HTML。所以 template() 的值
        只能是開發者寫死的字串，絕對不能接使用者輸入：render-blade
        插入的片段會重跑 <script>，這裡放進什麼就等於執行什麼。
    --}}
    @if($settings['template'])
        <template data-filedrop-template>{!! $settings['template'] !!}</template>
    @endif
</div>
