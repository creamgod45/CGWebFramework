<section {!! $component->attributesHtml(['class' => ['cg-cluster']]) !!}
         data-cluster="{{ $component->getSlug() }}"
         {!! $component->interactionAttributes() !!}>
    <header class="cg-cluster__header">
        <h2 class="cg-cluster__title">{{ $label }}</h2>
    </header>

    <nav class="cg-cluster__navigation" aria-label="{{ $label }}">
        @foreach($pages as $page)
            @if($page->isVisible())
                <a href="{{ $page->getUrl() ?? '#'.$page->getSlug() }}"
                   @if($activePage === $page) aria-current="page" class="is-active" @endif
                   data-page-link="{{ $page->getSlug() }}">{{ $page->getTitle() }}</a>
            @endif
        @endforeach
    </nav>

    @if($rendersActivePage && $activePage !== null)
        <div class="cg-cluster__page" data-active-page="{{ $activePage->getSlug() }}">
            {!! $activePage->toHtml() !!}
        </div>
    @endif
</section>
