<div {!! $component->attributesHtml(['class' => ['cg-table-shell']], ['data-component']) !!}
     data-component="table" {!! $component->interactionAttributes() !!}>
    <div class="cg-table-scroll">
        <table class="cg-table @if($striped) cg-table--striped @endif @if($hoverable) cg-table--hoverable @endif @if($compact) cg-table--compact @endif">
            <caption class="@if($caption === null) cg-visually-hidden @endif">
                {{ $caption ?? $accessibleLabel }}
            </caption>
            <thead>
                <tr>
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
                        <td class="cg-table__empty" colspan="{{ count($columns) }}">{{ $emptyState }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($pagination !== null)
        {!! $pagination->toHtml() !!}
    @endif
</div>
