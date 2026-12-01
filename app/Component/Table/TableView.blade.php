<div {!! $component->attributesHtml(['class' => ['cg-table-shell']], ['data-component']) !!}
     data-component="table" {!! $component->interactionAttributes() !!}>
    @if($toolbar !== null)
        <div class="cg-table-toolbar">
            @if($toolbar['searchable'] || $toolbar['filterControls'] !== [] || $toolbar['perPage'] !== null)
                <form class="cg-table-toolbar__form" method="GET" action="{{ $toolbar['action'] }}"
                      role="search" aria-label="{{ $accessibleLabel }}篩選">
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
                               maxlength="{{ \App\Component\Table\TableState::MAX_SEARCH_LENGTH }}" autocomplete="off">
                    @endif

                    @if($toolbar['filterControls'] !== [])
                        @if($toolbar['filtersLayout'] === 'inline')
                            <div class="cg-table-filters cg-table-filters--inline">
                                @foreach($toolbar['filterControls'] as $control) {!! $control !!} @endforeach
                            </div>
                        @else
                            <details class="cg-dropdown cg-dropdown--end cg-dropdown--lg cg-table-filters">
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

                    @if($toolbar['perPage'] !== null)
                        <label class="cg-visually-hidden" for="{{ $tableId }}-per-page">每頁筆數</label>
                        <select class="cg-field__control cg-select cg-table-toolbar__per-page"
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

            @if($toolbar['toggleableColumns'] !== [])
                <details class="cg-dropdown cg-dropdown--end cg-dropdown--md cg-table-columns">
                    <summary class="cg-action cg-dropdown-trigger cg-action--outline cg-action--neutral cg-action--md">
                        <span class="cg-action__label">欄位</span>
                    </summary>
                    <form class="cg-dropdown__panel cg-table-columns__panel" method="GET" action="{{ $toolbar['action'] }}">
                        @foreach($toolbar['columnsHiddenInputs'] as $input)
                            <input type="hidden" name="{{ $input['name'] }}" value="{{ $input['value'] }}">
                        @endforeach
                        <input type="hidden" name="{{ $toolbar['columnsName'] }}" value="">
                        <fieldset class="cg-table-columns__list">
                            <legend class="cg-visually-hidden">顯示欄位</legend>
                            @foreach($toolbar['toggleableColumns'] as $option)
                                <label class="cg-choice-field__row">
                                    <input type="checkbox" class="cg-choice-field__control cg-checkbox"
                                           name="{{ $toolbar['columnsName'] }}" value="{{ $option['key'] }}" @checked($option['checked'])>
                                    <span class="cg-field__label">{{ $option['label'] }}</span>
                                </label>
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
    @endif

    <div class="cg-table-scroll">
        <table class="cg-table @if($striped) cg-table--striped @endif @if($hoverable) cg-table--hoverable @endif @if($compact) cg-table--compact @endif @if($hasDetail) cg-table--grouped @endif">
            <caption class="@if($caption === null) cg-visually-hidden @endif">
                {{ $caption ?? $accessibleLabel }}
            </caption>
            <thead>
                <tr>
                    @if($hasDetail)
                        <th scope="col" class="cg-table__heading cg-table__toggle-cell"><span class="cg-visually-hidden">{{ $detailLabel }}</span></th>
                    @endif
                    @foreach($columns as $column)
                        <th scope="col" class="cg-table__heading cg-table-cell--{{ $column['align'] }} @if(! $column['wrap']) cg-table-cell--nowrap @endif"
                            data-column="{{ $column['key'] }}"
                            @if($column['sortDirection'] !== null) aria-sort="{{ $column['sortDirection'] === 'asc' ? 'ascending' : 'descending' }}" @endif>
                            @if($column['sortable'] && $column['sortUrl'] !== null)
                                <a class="cg-table__sort" href="{{ $column['sortUrl'] }}">
                                    <span>{{ $column['label'] }}</span>
                                    <span aria-hidden="true">{{ $column['sortDirection'] === 'asc' ? '↑' : ($column['sortDirection'] === 'desc' ? '↓' : '↕') }}</span>
                                </a>
                            @elseif($column['sortable'] && $column['sortBinding'] !== null)
                                <button type="button" class="cg-table__sort" {!! $column['sortBinding'] !!}>
                                    <span>{{ $column['label'] }}</span>
                                    <span aria-hidden="true">{{ $column['sortDirection'] === 'asc' ? '↑' : ($column['sortDirection'] === 'desc' ? '↓' : '↕') }}</span>
                                </button>
                            @else
                                {{ $column['label'] }}
                            @endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            @if($hasDetail)
                @forelse($rows as $row)
                    <tbody class="cg-table__group">
                        <tr data-row-key="{{ $row['key'] }}">
                            <td class="cg-table__cell cg-table__toggle-cell">
                                {{-- 真實 #anchor：無 JavaScript 時以 :target 展開，有 JavaScript 時改為切換。 --}}
                                <a class="cg-table__toggle" href="#{{ $row['detailId'] }}" role="button"
                                   aria-expanded="false" aria-controls="{{ $row['detailId'] }}" data-table-detail-toggle>
                                    {!! \App\Component\Icon\Icon::make('chevron-right')->size('sm')->toHtml() !!}
                                    <span class="cg-visually-hidden">展開{{ $detailLabel }}</span>
                                </a>
                            </td>
                            @foreach($row['cells'] as $cell)
                                <td class="cg-table__cell cg-table-cell--{{ $cell['align'] }} @if(! $cell['wrap']) cg-table-cell--nowrap @endif"
                                    data-column="{{ $cell['key'] }}">{!! $cell['html'] !!}</td>
                            @endforeach
                        </tr>
                        <tr class="cg-table__detail-row" id="{{ $row['detailId'] }}" data-table-detail>
                            <td class="cg-table__detail" colspan="{{ $colspan }}">
                                @if($row['detail']['entries'] !== [])
                                    <dl class="cg-table__detail-list">
                                        @foreach($row['detail']['entries'] as $entry)
                                            <div class="cg-table__detail-entry" data-column="{{ $entry['key'] }}">
                                                <dt>{{ $entry['label'] }}</dt>
                                                <dd>{!! $entry['html'] !!}</dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                @endif
                                @if($row['detail']['html'] !== null)
                                    <div class="cg-table__detail-content">{{ $row['detail']['html'] }}</div>
                                @endif
                            </td>
                        </tr>
                    </tbody>
                @empty
                    <tbody>
                        <tr>
                            <td class="cg-table__empty" colspan="{{ $colspan }}">{{ $emptyState }}</td>
                        </tr>
                    </tbody>
                @endforelse
            @else
                <tbody>
                    @forelse($rows as $row)
                        <tr data-row-key="{{ $row['key'] }}">
                            @foreach($row['cells'] as $cell)
                                <td class="cg-table__cell cg-table-cell--{{ $cell['align'] }} @if(! $cell['wrap']) cg-table-cell--nowrap @endif"
                                    data-column="{{ $cell['key'] }}">{!! $cell['html'] !!}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td class="cg-table__empty" colspan="{{ $colspan }}">{{ $emptyState }}</td>
                        </tr>
                    @endforelse
                </tbody>
            @endif
        </table>
    </div>

    @if($pagination !== null)
        {!! $pagination->toHtml() !!}
    @endif
</div>
