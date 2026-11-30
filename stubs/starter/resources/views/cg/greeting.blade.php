{{-- 專案自己的元件 view；$component 是 Greeting 實例 --}}
<section {!! $component->attributesHtml(['class' => ['cg-card', 'p-5']]) !!} data-component="greeting">
    <p class="text-lg font-semibold">嗨，{{ $name }} 👋</p>
    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
        這張卡片來自 <code>App\Component\Greeting</code>，不是套件內建元件。
    </p>
</section>
