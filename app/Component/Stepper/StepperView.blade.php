<nav {!! $component->attributesHtml(['class' => ['cg-stepper', 'cg-stepper--'.$orientation]], ['data-component', 'aria-label']) !!}
     data-component="stepper" aria-label="{{ $label }}" {!! $component->interactionAttributes() !!}>
    <ol class="cg-stepper__list">
        @foreach($steps as $step)
            <li {!! $step['component']->attributesHtml(['class' => [
                    'cg-step', 'cg-step--'.$step['status'], 'is-disabled' => $step['disabled'],
                ]], ['data-component', 'data-step', 'data-status']) !!}
                data-component="step" data-step="{{ $step['key'] }}" data-status="{{ $step['status'] }}">
                @if($step['url'] !== null && ! $step['disabled'])
                    <a class="cg-step__content" href="{{ $step['url'] }}"
                       @if(in_array($step['status'], ['current', 'error'], true)) aria-current="step" @endif
                       {!! $step['component']->interactionAttributes() !!}>
                @else
                    <span class="cg-step__content"
                          @if(in_array($step['status'], ['current', 'error'], true)) aria-current="step" @endif
                          @if($step['disabled']) aria-disabled="true" @endif
                          @if(! $step['disabled']) {!! $step['component']->interactionAttributes() !!} @endif>
                @endif
                    <span class="cg-step__marker">
                        @if($step['marker'] !== null)
                            {!! $step['marker']->toHtml() !!}
                        @elseif($numbered)
                            {{ $step['number'] }}
                        @else
                            <span class="cg-step__dot" aria-hidden="true"></span>
                        @endif
                    </span>
                    <span class="cg-step__text">
                        <span class="cg-step__label">{{ $step['label'] }}</span>
                        @if($step['description'] !== null)
                            <span class="cg-step__description">{{ $step['description'] }}</span>
                        @endif
                    </span>
                @if($step['url'] !== null && ! $step['disabled'])
                    </a>
                @else
                    </span>
                @endif
                @if(! $loop->last)<span class="cg-step__connector" aria-hidden="true"></span>@endif
            </li>
        @endforeach
    </ol>
</nav>
