@php
    $shellClasses = ['cg-table-shell'];
    $tableClasses = array_filter([
        'cg-table',
        $striped ? 'cg-table--striped' : null,
        $hoverable ? 'cg-table--hoverable' : null,
        $compact ? 'cg-table--compact' : null,
        $stickyHeader ? 'cg-table--sticky-header' : null,
        $stickyFooter ? 'cg-table--sticky-footer' : null,
        $stackOn !== null ? 'cg-table--stack-'.$stackOn : null,
        $transposed ? 'cg-table--transposed' : null,
    ]);
@endphp
<div {!! $component->attributesHtml(['class' => $shellClasses], ['data-component']) !!}
     data-component="table" data-table-id="{{ $tableId }}" data-table-layout="{{ $layoutComplexity }}"
     data-table-order-name="{{ $orderName }}" data-table-columns-name="{{ $columnsName }}"
     @if($reorderableColumns) data-table-reorderable-columns @endif
     @if($linkerNavigation !== null)
         data-table-linker="{{ $linkerNavigation['method'] }}"
         data-table-linker-extra="{{ json_encode((object) $linkerNavigation['extra'], JSON_UNESCAPED_UNICODE) }}"
         data-table-url="{{ $stateUrl }}"
     @endif
     {!! $component->interactionAttributes() !!}>
    @if($toolbar !== null)
        @include('cg-component::Table.partials.toolbar')
    @endif

    <span class="cg-visually-hidden" aria-live="polite" data-table-live></span>

    <div class="cg-table-scroll @if($maxHeight !== null) cg-table-scroll--{{ $maxHeight }} @endif">
        @if($transposed)
            @include('cg-component::Table.partials.transposed')
        @else
            <table class="{{ implode(' ', $tableClasses) }}">
                <caption class="@if($caption === null) cg-visually-hidden @endif">{{ $caption ?? $accessibleLabel }}</caption>
                <thead>
                    @foreach($headerRows as $headerRow)
                        <tr>
                            @foreach($headerRow as $heading)
                                @if($heading['type'] === 'leading')
                                    <th scope="col" class="cg-table__heading {{ $heading['class'] }}" @if($heading['rowspan'] > 1) rowspan="{{ $heading['rowspan'] }}" @endif>
                                        <span class="cg-visually-hidden">{{ $heading['label'] }}</span>
                                    </th>
                                @elseif($heading['type'] === 'group')
                                    <th scope="colgroup" colspan="{{ $heading['colspan'] }}"
                                        class="cg-table__heading cg-table__heading--group cg-table-cell--{{ $heading['align'] }}"
                                        data-column-group="{{ $heading['key'] }}"
                                        @if($reorderableColumns) data-table-column="{{ $heading['key'] }}" draggable="true" @endif>{{ $heading['label'] }}</th>
                                @else
                                    @php($column = $heading['column'])
                                    <th scope="col"
                                        class="cg-table__heading cg-table-cell--{{ $column['align'] }} @if(! $column['wrap']) cg-table-cell--nowrap @endif @if($heading['visibleFrom']) cg-table-col--from-{{ $heading['visibleFrom'] }} @endif"
                                        data-column="{{ $column['key'] }}"
                                        @if($heading['rowspan'] > 1) rowspan="{{ $heading['rowspan'] }}" @endif
                                        @if($reorderableColumns) data-table-column="{{ $column['key'] }}" draggable="true" @if($heading['parent']) data-table-parent="{{ $heading['parent'] }}" @endif @endif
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
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </thead>

                @forelse($sections as $section)
                    <tbody @class(['cg-table__group' => $section['group'] !== null, 'is-collapsed' => $section['group']['collapsed'] ?? false])
                           @if($section['group'] !== null) id="{{ $section['group']['id'] }}" data-table-group="{{ $section['group']['key'] }}" @endif
                           @if($reorder !== null && $reorder['active']) data-table-reorder-body @endif>
                        @if($section['group'] !== null)
                            <tr class="cg-table__group-header">
                                <th scope="rowgroup" colspan="{{ $colspan }}" class="cg-table__group-title">
                                    @if($section['group']['collapsible'])
                                        <button type="button" class="cg-table__icon-button cg-table__group-toggle" hidden
                                                aria-expanded="{{ $section['group']['collapsed'] ? 'false' : 'true' }}"
                                                aria-controls="{{ $section['group']['id'] }}" data-table-group-toggle>
                                            {!! \Cg\ComponentFramework\Component\Icon\Icon::make('chevron-right')->size('sm')->toHtml() !!}
                                            <span class="cg-visually-hidden">切換 {{ $section['group']['title'] }}</span>
                                        </button>
                                    @endif
                                    <span class="cg-table__group-label">{{ $section['group']['label'] }}：</span>
                                    <span>{{ $section['group']['title'] }}</span>
                                    <span class="cg-table__group-count">{{ $section['group']['count'] }} 筆</span>
                                </th>
                            </tr>
                        @endif

                        @foreach($section['rows'] as $row)
                            <tr @class(['cg-table__row', 'cg-table__row--even' => $row['even']]) data-row-key="{{ $row['key'] }}">
                                @if($row['handle'])
                                    <td class="cg-table__cell cg-table__handle-cell">
                                        @if($reorder['active'])
                                            <button type="button" class="cg-table__icon-button cg-table__handle" draggable="true" hidden
                                                    data-table-row-handle aria-describedby="{{ $tableId }}-reorder-help">
                                                {!! \Cg\ComponentFramework\Component\Icon\Icon::make('grip')->size('sm')->toHtml() !!}
                                                <span class="cg-visually-hidden">移動 {{ $row['key'] }}</span>
                                            </button>
                                        @endif
                                    </td>
                                @endif
                                @if($row['detailId'] !== null)
                                    <td class="cg-table__cell cg-table__toggle-cell">
                                        {{-- 真實 #anchor：無 JavaScript 時以 :target 展開，有 JavaScript 時改為切換。 --}}
                                        <a class="cg-table__toggle" href="#{{ $row['detailId'] }}" role="button"
                                           aria-expanded="false" aria-controls="{{ $row['detailId'] }}" data-table-detail-toggle>
                                            {!! \Cg\ComponentFramework\Component\Icon\Icon::make('chevron-right')->size('sm')->toHtml() !!}
                                            <span class="cg-visually-hidden">展開{{ $detailLabel }}</span>
                                        </a>
                                    </td>
                                @endif
                                @foreach($row['cells'] as $cell)
                                    <td class="cg-table__cell cg-table-cell--{{ $cell['align'] }} @if(! $cell['wrap']) cg-table-cell--nowrap @endif @if($cell['visibleFrom']) cg-table-col--from-{{ $cell['visibleFrom'] }} @endif"
                                        data-column="{{ $cell['key'] }}" data-label="{{ $cell['label'] }}"
                                        @if($cell['colspan'] > 1) colspan="{{ $cell['colspan'] }}" @endif>{!! $cell['html'] !!}</td>
                                @endforeach
                            </tr>
                            @if($row['detailId'] !== null)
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
                            @endif
                        @endforeach

                        @if($section['summaries'] !== null)
                            @include('cg-component::Table.partials.summary-row', [
                                'summaryRow' => ['label' => '小計', 'leading' => $leading, 'cells' => $section['summaries'], 'scope' => 'group'],
                                'rowClass' => 'cg-table__group-summary',
                            ])
                        @endif
                    </tbody>
                @empty
                    <tbody>
                        <tr>
                            <td class="cg-table__empty" colspan="{{ $colspan }}">{{ $emptyState }}</td>
                        </tr>
                    </tbody>
                @endforelse

                @if($footerRows !== [])
                    <tfoot>
                        @foreach($footerRows as $summaryRow)
                            @include('cg-component::Table.partials.summary-row', ['summaryRow' => $summaryRow, 'rowClass' => 'cg-table__summary-row'])
                        @endforeach
                    </tfoot>
                @endif
            </table>
        @endif
    </div>

    @if($reorder !== null)
        <form id="{{ $reorder['formId'] }}" class="cg-table-reorder" hidden data-table-reorder-form>
            @foreach($reorder['keys'] as $key)
                <input type="hidden" name="order[]" value="{{ $key }}">
            @endforeach
            <input type="hidden" name="offset" value="{{ $reorder['offset'] }}">
            <button type="button" data-table-reorder-submit {!! $reorder['binding'] !!}>儲存順序</button>
        </form>
        <p id="{{ $tableId }}-reorder-help" class="cg-visually-hidden">
            拖曳或聚焦後按上下方向鍵移動列{{ $reorder['active'] ? '' : '（目前以其他欄位排序或分組，暫停拖曳）' }}。
        </p>
    @endif

    @if($pagination !== null)
        {!! $pagination->toHtml() !!}
    @endif
</div>
