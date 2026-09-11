<div {!! $component->attributesHtml(['class' => ['cg-modal', 'cg-modal--'.$variant]]) !!}
     data-component="{{ $component->nodeType() }}"
     {!! $modalAttributes !!}
     {!! $component->interactionAttributes() !!}>
    <div class="cg-modal-backdrop" data-modal-dismiss></div>

    <div class="cg-modal-panel" tabindex="-1">
        <header class="cg-modal-head">
            <div class="cg-modal-heading">
                @if($titleId !== null)
                    <h2 class="cg-modal-title" id="{{ $titleId }}">{{ $title }}</h2>
                @endif

                @if($descriptionId !== null)
                    <p class="cg-modal-description" id="{{ $descriptionId }}">{{ $description }}</p>
                @endif
            </div>

            @if($closeButton)
                {!! $closeAction->toHtml() !!}
            @endif
        </header>

        <div class="cg-modal-body" id="{{ $component->bodyId() }}">
            {!! $body->toHtml() !!}
        </div>

        @if(! $footer->getComponents()->isEmpty())
            <footer class="cg-modal-foot">
                {!! $footer->getComponents()->toHtml() !!}
            </footer>
        @endif
    </div>
</div>
