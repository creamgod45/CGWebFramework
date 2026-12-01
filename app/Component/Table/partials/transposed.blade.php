{{-- 轉置：欄位是列（th scope="row"），紀錄是欄（th scope="col"）。 --}}
<table class="{{ implode(' ', $tableClasses) }}">
    <caption class="@if($caption === null) cg-visually-hidden @endif">{{ $caption ?? $accessibleLabel }}</caption>
    <thead>
        <tr>
            <td class="cg-table__heading cg-table__corner" @if($transposedData['grouped']) colspan="2" @endif></td>
            @foreach($transposedData['records'] as $record)
                <th scope="col" class="cg-table__heading" data-row-key="{{ $record['key'] }}">{!! $record['title'] instanceof \Illuminate\Contracts\Support\Htmlable ? $record['title']->toHtml() : $record['title'] !!}</th>
            @endforeach
            @foreach($transposedData['summaryLabels'] as $summaryLabel)
                <th scope="col" class="cg-table__heading cg-table__summary-heading">{{ $summaryLabel }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse($transposedData['rows'] as $index => $row)
            <tr @class(['cg-table__row', 'cg-table__row--even' => $index % 2 === 1]) data-column="{{ $row['column']['key'] }}">
                @if($row['group'] !== null)
                    <th scope="rowgroup" class="cg-table__heading cg-table__heading--group" rowspan="{{ $row['group']['rowspan'] }}">{{ $row['group']['label'] }}</th>
                @elseif($transposedData['grouped'] && ! $row['inGroup'])
                    <td class="cg-table__heading"></td>
                @endif
                <th scope="row" class="cg-table__heading cg-table-cell--start"
                    @if($row['column']['sortDirection'] !== null) aria-sort="{{ $row['column']['sortDirection'] === 'asc' ? 'ascending' : 'descending' }}" @endif>
                    @if($row['column']['sortable'] && $row['column']['sortUrl'] !== null)
                        <a class="cg-table__sort" href="{{ $row['column']['sortUrl'] }}">
                            <span>{{ $row['column']['label'] }}</span>
                            <span aria-hidden="true">{{ $row['column']['sortDirection'] === 'asc' ? '↑' : ($row['column']['sortDirection'] === 'desc' ? '↓' : '↕') }}</span>
                        </a>
                    @else
                        {{ $row['column']['label'] }}
                    @endif
                </th>
                @foreach($row['cells'] as $cell)
                    <td class="cg-table__cell cg-table-cell--{{ $row['column']['align'] }}">{!! $cell !!}</td>
                @endforeach
                @foreach($row['summaries'] as $entries)
                    <td class="cg-table__cell cg-table__summary-cell cg-table-cell--{{ $row['column']['align'] }}">
                        <span class="cg-table__summary-list">
                        @foreach($entries as $entry)
                            <span class="cg-table__summary">
                                <span class="cg-table__summary-label">{{ $entry['label'] }}</span>
                                <span class="cg-table__summary-value">{{ $entry['html'] ?? '—' }}</span>
                            </span>
                        @endforeach
                            </span>
                    </td>
                @endforeach
            </tr>
        @empty
            <tr><td class="cg-table__empty">{{ $emptyState }}</td></tr>
        @endforelse
        @if($isEmpty)
            <tr><td class="cg-table__empty" colspan="{{ count($transposedData['rows']) > 0 ? 2 : 1 }}">{{ $emptyState }}</td></tr>
        @endif
    </tbody>
</table>
