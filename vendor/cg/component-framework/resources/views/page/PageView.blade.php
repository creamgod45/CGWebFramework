<main {!! $component->attributesHtml(['class' => ['cg-page']]) !!}
      data-page="{{ $component->getSlug() }}"
      {!! $component->interactionAttributes() !!}>
    <header class="cg-page__header">
        <h1 class="cg-page__title">{{ $title }}</h1>
    </header>

    <div class="cg-page__schemas">
        {!! $schemas->toHtml() !!}
    </div>
</main>
