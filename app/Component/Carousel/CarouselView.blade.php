<section {!! $component->attributesHtml(['class' => [
             'cg-carousel', 'cg-carousel--'.$aspect, 'cg-carousel--'.$effect,
         ]], [
             'id', 'data-component', 'data-carousel', 'data-carousel-active', 'data-carousel-loop',
             'data-carousel-autoplay', 'role', 'aria-roledescription', 'aria-label', 'tabindex',
         ]) !!}
         id="{{ $domId }}" data-component="carousel" data-carousel="{{ $stateKey }}"
         data-carousel-active="{{ $activeSlide }}" data-carousel-loop="{{ $shouldLoop ? 'true' : 'false' }}"
         data-carousel-autoplay="{{ $autoplayMilliseconds }}" role="region"
         aria-roledescription="carousel" aria-label="{{ $label }}" tabindex="0"
         {!! $component->interactionAttributes() !!}>
    <div class="cg-carousel__viewport" data-carousel-live
         aria-live="{{ $autoplayMilliseconds > 0 ? 'off' : 'polite' }}" aria-atomic="false">
        @foreach($slides as $slide)
            @php
                $selected = $slide['key'] === $activeSlide;
                $slideLabel = ($loop->iteration).' / '.($loop->count)
                    .($slide['label'] !== null ? ': '.$slide['label'] : '');
            @endphp
            <article {!! $slide['component']->attributesHtml(
                         ['class' => ['cg-carousel__slide', 'is-active' => $selected]],
                         ['id', 'data-component', 'data-carousel-slide', 'role', 'aria-roledescription', 'aria-label', 'hidden'],
                     ) !!}
                     id="{{ $domId }}-slide-{{ $slide['key'] }}" data-component="carousel-slide"
                     data-carousel-slide="{{ $slide['key'] }}" role="group" aria-roledescription="slide"
                     aria-label="{{ $slideLabel }}" @if(! $selected) hidden @endif
                     {!! $slide['component']->interactionAttributes() !!}>
                <div class="cg-carousel__media">{!! $slide['content']->toHtml() !!}</div>
                @if($slide['title'] !== null || $slide['description'] !== null)
                    <div class="cg-carousel__caption">
                        @if($slide['title'] !== null)<div class="cg-carousel__title">{{ $slide['title'] }}</div>@endif
                        @if($slide['description'] !== null)<div class="cg-carousel__description">{{ $slide['description'] }}</div>@endif
                    </div>
                @endif
            </article>
        @endforeach
    </div>

    @if($controls)
        <button type="button" class="cg-carousel__control cg-carousel__control--previous"
                data-carousel-previous aria-label="{{ __('Previous slide') }}">
            <span aria-hidden="true">‹</span>
        </button>
        <button type="button" class="cg-carousel__control cg-carousel__control--next"
                data-carousel-next aria-label="{{ __('Next slide') }}">
            <span aria-hidden="true">›</span>
        </button>
    @endif

    @if($indicators)
        <div class="cg-carousel__indicators" role="group" aria-label="{{ __('Choose slide') }}">
            @foreach($slides as $slide)
                <button type="button" class="cg-carousel__indicator @if($slide['key'] === $activeSlide) is-active @endif"
                        data-carousel-to="{{ $slide['key'] }}"
                        aria-label="{{ __('Go to slide :number', ['number' => $loop->iteration]) }}"
                        @if($slide['key'] === $activeSlide) aria-current="true" @endif></button>
            @endforeach
        </div>
    @endif

    @if($autoplayMilliseconds > 0)
        <button type="button" class="cg-carousel__pause" data-carousel-pause
                data-carousel-play-label="{{ __('Play carousel') }}"
                data-carousel-pause-label="{{ __('Pause carousel') }}"
                aria-label="{{ __('Pause carousel') }}" aria-pressed="false">
            <span data-carousel-pause-icon aria-hidden="true">Ⅱ</span>
        </button>
    @endif
</section>
