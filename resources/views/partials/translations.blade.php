@php
    use App\Support\TranslationExporter;

    /**
     * 把 lang/{locale}/*.php 導出成 window.trans。
     *
     * @include('partials.translations')                     只導出 view 群組
     * @include('partials.translations', ['groups' => ['view', 'validation']])
     * @include('partials.translations', ['groups' => '*'])  全部群組
     *
     * 資料來源見 App\Support\TranslationExporter：
     * 有 bootstrap/cache/lang.php 就吃 cache，改翻譯不會自動生效，
     * 要跑 `php artisan lang:cache`（或 `lang:clear` / `optimize:clear`）。
     */
    $locale = app()->getLocale();
    $translations = app(TranslationExporter::class)->export($locale, $groups ?? ['view']);

    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
@endphp
<script>
    window.locale = @json($locale, $flags);
    window.trans = @json($translations, $flags);

    /**
     * 取翻譯字串，用法與 Blade 的 __() 一致。
     *   __('view.components.login.button')
     *   __('validation.max.string', {attribute: 'name', max: 10})
     * 查無 key 時回傳 key 本身，方便看出漏翻。
     */
    window.__ = function (key, replace) {
        const line = String(key).split('.').reduce(
            (carry, segment) => (carry === null || typeof carry !== 'object') ? null : (carry[segment] ?? null),
            window.trans
        );

        if (typeof line !== 'string') {
            return key;
        }

        return Object.entries(replace || {}).reduce(
            (carry, [name, value]) => carry.replaceAll(':' + name, value),
            line
        );
    };
</script>
