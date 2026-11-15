@php
    $cssVars = collect($styleVars)->map(fn ($value, $name) => $name.':'.$value)->implode(';');
@endphp
<section {!! $component->attributesHtml(['class' => ['cg-chart', 'cg-chart--'.$spec['type']]], [
             'id', 'data-component', 'data-chart', 'data-chart-source', 'data-chart-source-args', 'role', 'aria-label', 'style',
         ]) !!}
         id="{{ $domId }}" data-component="chart"
         data-chart="{{ $chartAttributes['data-chart'] }}"
         @if(isset($spec['source'])) data-chart-source="{{ $spec['source'] }}" @endif
         @if($chartAttributes['data-chart-source-args']) data-chart-source-args="{{ $chartAttributes['data-chart-source-args'] }}" @endif
         role="figure" aria-label="{{ $label }}"
         style="--cg-chart-height: {{ $height }};{{ $cssVars }}"
         {!! $component->interactionAttributes() !!}>

    @if($title)
        <header class="cg-chart__header">
            <h3 class="cg-chart__title">{{ $title }}</h3>
            @if($subtitle)
                <p class="cg-chart__subtitle">{{ $subtitle }}</p>
            @endif
        </header>
    @endif

    @if(count($ranges) || count($granularity) || count($exportFormats) || $canRefresh)
        <div class="cg-chart__toolbar" role="toolbar" aria-label="{{ __('Chart tools') }}">
            @if(count($ranges))
                <div class="cg-chart__group" role="group" aria-label="{{ __('Time range') }}">
                    @foreach($ranges as $range)
                        <button type="button" class="cg-chart__button" data-chart-range="{{ $range }}">{{ $range === 'all' ? __('All') : $range }}</button>
                    @endforeach
                </div>
            @endif

            @if(count($granularity))
                <label class="cg-chart__group">
                    <span class="cg-chart__hint">{{ __('Interval') }}</span>
                    <select class="cg-chart__select" data-chart-granularity>
                        <option value="">{{ __('Auto') }}</option>
                        @foreach($granularity as $unit)
                            <option value="{{ $unit }}">{{ $unit }}</option>
                        @endforeach
                    </select>
                </label>
            @endif

            <div class="cg-chart__group cg-chart__group--end">
                @if(! in_array($spec['type'], ['pie', 'donut', 'gantt', 'raw'], true))
                    <button type="button" class="cg-chart__button" data-chart-reset>{{ __('Reset zoom') }}</button>
                @endif
                @if($canRefresh)
                    <button type="button" class="cg-chart__button" data-chart-reload>{{ __('Refresh') }}</button>
                @endif
                @if(count($exportFormats))
                    <details class="cg-chart__menu">
                        <summary class="cg-chart__button">{{ __('Export') }}</summary>
                        <div class="cg-chart__menu-list" role="menu">
                            @foreach($exportFormats as $format)
                                <button type="button" role="menuitem" class="cg-chart__menu-item" data-chart-export="{{ $format }}">{{ strtoupper($format) }}</button>
                            @endforeach
                        </div>
                    </details>
                @endif
            </div>
        </div>
    @endif

    <div class="cg-chart__stage">
        <div class="cg-chart__canvas" data-chart-canvas></div>

        @if($showsEmpty)
            {{-- 沒有可畫資料時由 JS 顯示；純 HTML 也可以自己放一個 [data-chart-empty] --}}
            <div class="cg-chart__empty" data-chart-empty role="status" @if($emptyHidden) hidden @endif>
                <strong>{{ $emptyText }}</strong>
                @if($emptyHint)
                    <span>{{ $emptyHint }}</span>
                @endif
            </div>
        @endif
    </div>

    @if(($spec['scrollbar']['x'] ?? false) && in_array($spec['type'], ['line', 'area', 'step', 'column', 'scatter'], true))
        {{-- 範圍滑桿：HTML 元件，由綁定層控制，不依賴圖表庫的 canvas 互動，任何驅動都能用 --}}
        <div class="cg-chart__scroll" data-chart-scroll data-full="true" role="group" aria-label="{{ __('Zoom range') }}" hidden>
            <div class="cg-chart__scroll-thumb" data-chart-scroll-thumb tabindex="0" role="slider" aria-label="{{ __('Zoom range') }}">
                <span class="cg-chart__scroll-grip" data-chart-scroll-grip="start"></span>
                <span class="cg-chart__scroll-grip" data-chart-scroll-grip="end"></span>
            </div>
        </div>
    @endif

    @if($hasReadout)
        <div class="cg-chart__readout" data-chart-readout aria-live="polite"></div>
    @endif

    <div class="cg-chart__status" data-chart-status role="status" hidden></div>

    <script type="application/json" data-chart-data>{!! json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR) !!}</script>
</section>
