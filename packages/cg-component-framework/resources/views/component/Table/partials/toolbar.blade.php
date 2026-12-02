<div class="cg-table-toolbar">
    @if($toolbar['searchable'] || $toolbar['filterControls'] !== [] || $toolbar['perPage'] !== null || $toolbar['groupSelect'] !== null)
        <form class="cg-table-toolbar__form" method="GET" action="{{ $toolbar['action'] }}"
              role="search" aria-label="{{ $accessibleLabel }}篩選" data-table-state-form>
            @foreach($toolbar['hiddenInputs'] as $input)
                <input type="hidden" name="{{ $input['name'] }}" value="{{ $input['value'] }}">
            @endforeach
            @if($toolbar['filterControls'] !== [])
                <input type="hidden" name="{{ $toolbar['filtersSentinelName'] }}" value="1">
            @endif

            @if($toolbar['searchable'])
                <label class="cg-visually-hidden" for="{{ $tableId }}-search">{{ $toolbar['searchPlaceholder'] }}</label>
                <input type="search" class="cg-field__control cg-table-toolbar__search"
                       id="{{ $tableId }}-search" name="{{ $toolbar['searchName'] }}"
                       value="{{ $toolbar['searchValue'] }}" placeholder="{{ $toolbar['searchPlaceholder'] }}"
                       maxlength="{{ \Cg\ComponentFramework\Component\Table\TableState::MAX_SEARCH_LENGTH }}" autocomplete="off">
            @endif

            @if($toolbar['filterControls'] !== [])
                @if($toolbar['filtersLayout'] === 'inline')
                    <div class="cg-table-filters cg-table-filters--inline">
                        @foreach($toolbar['filterControls'] as $control) {!! $control !!} @endforeach
                    </div>
                @else
                    <details class="cg-dropdown cg-dropdown--end cg-dropdown--lg cg-table-filters" @if($toolbar['hasFilterErrors']) open @endif>
                        <summary class="cg-action cg-dropdown-trigger cg-action--outline cg-action--neutral cg-action--md">
                            <span class="cg-action__label">篩選</span>
                            @if($toolbar['activeFilterCount'] > 0)
                                <span class="cg-table-toolbar__count">{{ $toolbar['activeFilterCount'] }}</span>
                                <span class="cg-visually-hidden">個篩選已啟用</span>
                            @endif
                        </summary>
                        <div class="cg-dropdown__panel cg-table-filters__panel">
                            @foreach($toolbar['filterControls'] as $control) {!! $control !!} @endforeach
                        </div>
                    </details>
                @endif
            @endif

            @if($toolbar['groupSelect'] !== null)
                <label class="cg-visually-hidden" for="{{ $tableId }}-group">分組</label>
                <select class="cg-field__control cg-select cg-table-toolbar__select"
                        id="{{ $tableId }}-group" name="{{ $toolbar['groupSelect']['name'] }}">
                    @foreach($toolbar['groupSelect']['options'] as $value => $optionLabel)
                        <option value="{{ $value }}" @selected((string) $value === $toolbar['groupSelect']['current'])>{{ $value === \Cg\ComponentFramework\Component\Table\TableState::NO_GROUP ? $optionLabel : '依'.$optionLabel.'分組' }}</option>
                    @endforeach
                </select>
            @endif

            @if($toolbar['perPage'] !== null)
                <label class="cg-visually-hidden" for="{{ $tableId }}-per-page">每頁筆數</label>
                <select class="cg-field__control cg-select cg-table-toolbar__select"
                        id="{{ $tableId }}-per-page" name="{{ $toolbar['perPageName'] }}">
                    @foreach($toolbar['perPageOptions'] as $option)
                        <option value="{{ $option }}" @selected($option === $toolbar['perPage'])>每頁 {{ $option }} 筆</option>
                    @endforeach
                </select>
            @endif

            <button type="submit" class="cg-action cg-button cg-action--solid cg-action--primary cg-action--md">
                <span class="cg-action__label">套用</span>
            </button>
            @if($toolbar['resetUrl'] !== null)
                <a class="cg-action cg-action--ghost cg-action--neutral cg-action--md" href="{{ $toolbar['resetUrl'] }}">
                    <span class="cg-action__label">重設</span>
                </a>
            @endif
        </form>
    @endif

    @if($toolbar['menuColumns'] !== [])
        <details class="cg-dropdown cg-dropdown--end cg-dropdown--md cg-table-columns">
            <summary class="cg-action cg-dropdown-trigger cg-action--outline cg-action--neutral cg-action--md">
                <span class="cg-action__label">欄位</span>
            </summary>
            <form class="cg-dropdown__panel cg-table-columns__panel" method="GET" action="{{ $toolbar['action'] }}" data-table-state-form data-table-columns-form>
                @foreach($toolbar['columnsHiddenInputs'] as $input)
                    <input type="hidden" name="{{ $input['name'] }}" value="{{ $input['value'] }}">
                @endforeach
                <input type="hidden" name="{{ $toolbar['columnsName'] }}" value="">
                <fieldset class="cg-table-columns__list">
                    <legend class="cg-visually-hidden">顯示欄位</legend>
                    @foreach($toolbar['menuColumns'] as $option)
                        <div class="cg-table-columns__item" data-table-menu-column="{{ $option['key'] }}">
                            <label class="cg-choice-field__row">
                                @if($option['toggleable'])
                                    <input type="checkbox" class="cg-choice-field__control cg-checkbox" data-table-column-toggle
                                           name="{{ $toolbar['columnsName'] }}" value="{{ $option['key'] }}" @checked($option['checked'])>
                                @endif
                                <span class="cg-field__label">{{ $option['label'] }}</span>
                            </label>
                            @if($toolbar['reorderColumns'])
                                {{-- 鍵盤可用的欄位排序；需要 JavaScript，綁定後才顯示。 --}}
                                <span class="cg-table-columns__move" hidden data-table-column-move>
                                    <button type="button" class="cg-table__icon-button" data-direction="-1"><span aria-hidden="true">↑</span><span class="cg-visually-hidden">上移 {{ $option['label'] }}</span></button>
                                    <button type="button" class="cg-table__icon-button" data-direction="1"><span aria-hidden="true">↓</span><span class="cg-visually-hidden">下移 {{ $option['label'] }}</span></button>
                                </span>
                            @endif
                        </div>
                    @endforeach
                </fieldset>
                <button type="submit" class="cg-action cg-button cg-action--solid cg-action--primary cg-action--sm">
                    <span class="cg-action__label">套用</span>
                </button>
            </form>
        </details>
    @endif
</div>

@if($toolbar['indicators'] !== [])
    <ul class="cg-table-indicators" aria-label="目前篩選">
        @foreach($toolbar['indicators'] as $indicator)
            <li class="cg-table-indicators__item">
                <span>{{ $indicator['label'] }}</span>
                <a class="cg-table-indicators__remove" href="{{ $indicator['removeUrl'] }}">
                    <span aria-hidden="true">×</span>
                    <span class="cg-visually-hidden">移除篩選 {{ $indicator['label'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
@endif
