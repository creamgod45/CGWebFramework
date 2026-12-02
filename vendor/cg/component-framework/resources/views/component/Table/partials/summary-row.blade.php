{{-- 彙總列：tfoot 的本頁小計／總計，以及群組小計。標題會合併前導欄與開頭沒有彙總的欄位。 --}}
@php
    $cells = $summaryRow['cells'];
    $merged = 0;
    foreach ($cells as $cell) {
        if ($cell['entries'] !== []) {
            break;
        }
        $merged++;
    }
    $labelSpan = $summaryRow['leading'] + $merged;
@endphp
<tr class="{{ $rowClass }}" data-summary-scope="{{ $summaryRow['scope'] }}">
    @if($labelSpan > 0)
        <th scope="row" class="cg-table__cell cg-table__summary-label" @if($labelSpan > 1) colspan="{{ $labelSpan }}" @endif>{{ $summaryRow['label'] }}</th>
    @endif
    @foreach(array_slice($cells, $merged) as $index => $cell)
        <td class="cg-table__cell cg-table-cell--{{ $cell['align'] }} @if($cell['visibleFrom']) cg-table-col--from-{{ $cell['visibleFrom'] }} @endif @if($cell['entries'] === []) cg-table__summary-empty @endif"
            data-column="{{ $cell['key'] }}" data-label="{{ $cell['label'] }}">
            @if($index === 0 && $labelSpan === 0)
                <span class="cg-visually-hidden">{{ $summaryRow['label'] }}</span>
            @endif
            <span class="cg-table__summary-list">
            @foreach($cell['entries'] as $entry)
                <span class="cg-table__summary">
                    <span class="cg-table__summary-label">{{ $entry['label'] }}</span>
                    <span class="cg-table__summary-value">{{ $entry['html'] ?? '—' }}</span>
                </span>
            @endforeach
                </span>
        </td>
    @endforeach
</tr>
