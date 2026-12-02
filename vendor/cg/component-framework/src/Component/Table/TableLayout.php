<?php

namespace Cg\ComponentFramework\Component\Table;

use Cg\ComponentFramework\Component\Pagination\Pagination;
use Cg\ComponentFramework\Component\Table\Filters\BaseFilter;
use Cg\ComponentFramework\Support\Linker\LinkerAttributes;
use Closure;
use Illuminate\Contracts\Pagination\CursorPaginator as CursorPaginatorContract;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * 把 TableResult 轉成 Blade 需要的結構（表頭列、資料區段、彙總列、工具列）。
 *
 * 與 Table::resolve() 分開，讓「資料」與「呈現」各自可測、各自可替換：
 * 需要不同輸出（例如匯出 CSV）時直接使用 TableResult，不必經過這裡。
 *
 * @internal
 */
final class TableLayout
{
    private string $tableId;

    public function __construct(private readonly Table $table, private readonly TableResult $result)
    {
        $this->tableId = $table->tableId();
    }

    /** @return array<string, mixed> */
    public function build(): array
    {
        $table = $this->table;
        $result = $this->result;
        $hasDetail = $result->detailColumns !== [] || $table->config('detail') !== null;
        $reorder = $this->reorderData();
        $leading = ($hasDetail ? 1 : 0) + ($reorder !== null ? 1 : 0);
        $transposed = (bool) $table->config('transposed');
        $complex = $transposed || $this->hasColumnGroups() || $this->hasColspan();

        return [
            'tableId' => $this->tableId,
            'accessibleLabel' => $table->config('accessibleLabel'),
            'caption' => $table->config('caption'),
            'emptyState' => $table->config('emptyState'),
            'striped' => $table->config('striped'),
            'hoverable' => $table->config('hoverable'),
            'compact' => $table->config('compact'),
            'stickyHeader' => $table->config('stickyHeader'),
            'stickyFooter' => $table->config('stickyFooter'),
            'maxHeight' => $table->config('maxHeight'),
            'stackOn' => $transposed ? null : $table->config('stackOn'),
            'transposed' => $transposed,
            'layoutComplexity' => $complex ? 'complex' : 'simple',
            'reorderableColumns' => $table->config('reorderableColumns') && ! $transposed,
            'orderName' => $table->paramName('order').'[]',
            'columnsName' => $table->paramName('columns').'[]',
            'linkerNavigation' => $table->config('linkerNavigation'),
            'stateUrl' => $table->urlFor($result->state, keepPage: true),
            'hasDetail' => $hasDetail,
            'detailLabel' => $table->config('detailLabel'),
            'reorder' => $reorder,
            'leading' => $leading,
            'colspan' => count($result->tableColumns) + $leading,
            'headerRows' => $transposed ? [] : $this->headerRows($hasDetail, $reorder !== null),
            'sections' => $transposed ? [] : $this->sections($hasDetail, $reorder !== null),
            'footerRows' => $transposed ? [] : $this->footerRows($leading),
            'transposedData' => $transposed ? $this->transposedData() : null,
            'isEmpty' => $result->rows === [],
            'pagination' => $this->resolvePagination($result->paginator),
            'toolbar' => $this->toolbarData(),
        ];
    }

    // ── 表頭 ───────────────────────────────────────────────────────────────

    /** @return list<list<array<string, mixed>>> */
    private function headerRows(bool $hasDetail, bool $hasHandle): array
    {
        $grouped = $this->hasColumnGroups();
        $rowspan = $grouped ? 2 : 1;
        $first = [];
        $second = [];

        if ($hasHandle) {
            $first[] = ['type' => 'leading', 'rowspan' => $rowspan, 'label' => '拖曳排序', 'class' => 'cg-table__handle-cell'];
        }

        if ($hasDetail) {
            $first[] = ['type' => 'leading', 'rowspan' => $rowspan, 'label' => $this->table->config('detailLabel'), 'class' => 'cg-table__toggle-cell'];
        }

        foreach ($this->result->tree as $node) {
            $leaves = $this->tableLeaves($node);

            if ($leaves === []) {
                continue;
            }

            if ($node instanceof ColumnGroup) {
                $first[] = [
                    'type' => 'group',
                    'key' => $node->key(),
                    'label' => $node->getLabel(),
                    'align' => $node->getAlign(),
                    'colspan' => count($leaves),
                    'rowspan' => 1,
                ];

                foreach ($leaves as $leaf) {
                    $second[] = $this->columnHeading($leaf, 1, (string) $node->key());
                }

                continue;
            }

            $first[] = $this->columnHeading($leaves[0], $rowspan, null);
        }

        return $grouped ? [$first, $second] : [$first];
    }

    /** @return array<string, mixed> */
    private function columnHeading(Column $column, int $rowspan, ?string $parent): array
    {
        return [
            'type' => 'column',
            'rowspan' => $rowspan,
            'colspan' => 1,
            'parent' => $parent,
            'visibleFrom' => $column->getVisibleFrom(),
            'column' => $column->headingData($this->sortContext($column)),
        ];
    }

    /** @return array<string, mixed> */
    private function sortContext(Column $column): array
    {
        if (! $column->isManagedSortable()) {
            return [];
        }

        $state = $this->result->state;
        $current = $this->result->sortColumn === $column->key() ? $this->result->sortDirection : null;
        // 排序循環：未排序 → 升冪 → 降冪 → 回到預設。
        $next = match ($current) {
            null => 'asc',
            'asc' => 'desc',
            default => null,
        };

        return [
            'sortDirection' => $current,
            'nextDirection' => $next ?? 'asc',
            'sortUrl' => $this->table->urlFor($state->with([
                'sortColumn' => $next === null ? null : $column->key(),
                'sortDirection' => $next,
            ])),
        ];
    }

    // ── 資料區段 ───────────────────────────────────────────────────────────

    /** @return list<array<string, mixed>> */
    private function sections(bool $hasDetail, bool $hasHandle): array
    {
        $result = $this->result;
        $sections = [];
        $current = null;
        $even = false;

        foreach ($result->rows as $row) {
            $groupKey = $row['group'];

            if ($current === null || $current['groupKey'] !== $groupKey) {
                if ($current !== null) {
                    $sections[] = $this->finishSection($current);
                }

                $current = ['groupKey' => $groupKey, 'rows' => []];
                $even = false;
            }

            $current['rows'][] = $this->rowData($row, $hasDetail, $hasHandle, $even);
            $even = ! $even;
        }

        if ($current !== null) {
            $sections[] = $this->finishSection($current);
        }

        return $sections;
    }

    /** @param array{groupKey: string|null, rows: list<array<string, mixed>>} $section */
    private function finishSection(array $section): array
    {
        $key = $section['groupKey'];
        $group = $this->result->group;

        if ($key === null || $group === null) {
            return ['group' => null, 'rows' => $section['rows'], 'summaries' => null];
        }

        $meta = $this->result->groups[$key];
        $summaries = $this->result->groupSummaries[$key] ?? [];

        return [
            'group' => [
                'key' => $key,
                'id' => $this->tableId.'-group-'.substr(hash('xxh128', $key), 0, 8),
                'label' => $group->getLabel(),
                'title' => $meta['title'],
                'count' => $meta['count'],
                'collapsible' => $group->isCollapsible(),
                'collapsed' => $group->isCollapsed(),
            ],
            'rows' => $section['rows'],
            'summaries' => $summaries === [] ? null : $this->summaryCells($summaries),
        ];
    }

    /**
     * @param  array{record: mixed, key: int|string, index: int, group: string|null}  $row
     * @return array<string, mixed>
     */
    private function rowData(array $row, bool $hasDetail, bool $hasHandle, bool $even): array
    {
        $columns = $this->result->tableColumns;
        $cells = [];
        $skip = 0;

        foreach ($columns as $position => $column) {
            if ($skip > 0) {
                $skip--;

                continue;
            }

            $span = min($column->getColspan($row['record']), count($columns) - $position);
            $skip = $span - 1;
            $heading = $column->headingData();
            $cells[] = [
                'key' => $column->key(),
                'align' => $heading['align'],
                'wrap' => $heading['wrap'],
                'colspan' => $span,
                'label' => $this->plain($heading['label']),
                'visibleFrom' => $column->getVisibleFrom(),
                'html' => $column->resolveCell($row['record'], $row['key'], $row['index'], $this->result->columnSet),
            ];
        }

        $detailId = $hasDetail ? $this->tableId.'-detail-'.$row['index'] : null;

        return [
            'key' => $row['key'],
            'even' => $even,
            'cells' => $cells,
            'handle' => $hasHandle,
            'detailId' => $detailId,
            'detail' => $hasDetail ? $this->detailData($row) : null,
        ];
    }

    /**
     * @param  array{record: mixed, key: int|string, index: int, group: string|null}  $row
     * @return array{entries: list<array<string, mixed>>, html: string|Htmlable|null}
     */
    private function detailData(array $row): array
    {
        $entries = array_map(fn (Column $column): array => [
            'key' => $column->key(),
            'label' => $column->getLabel(),
            'html' => $column->resolveCell($row['record'], $row['key'], $row['index'], $this->result->columnSet),
        ], $this->result->detailColumns);

        $detail = $this->table->config('detail');
        $html = $detail === null ? null : $detail($row['record'], $this->table);

        if ($html !== null && ! is_string($html) && ! $html instanceof Htmlable) {
            throw new InvalidArgumentException('Table detail 必須回傳 string、Htmlable 或 null。');
        }

        return ['entries' => $entries, 'html' => $html];
    }

    // ── 彙總 ───────────────────────────────────────────────────────────────

    /** @return list<array<string, mixed>> */
    private function footerRows(int $leading): array
    {
        $rows = [];
        $labels = $this->table->config('summaryLabels');

        foreach (['page', 'all'] as $scope) {
            $summaries = $this->result->summaries[$scope] ?? [];

            if ($summaries === []) {
                continue;
            }

            $rows[] = ['scope' => $scope, 'label' => $labels[$scope], 'leading' => $leading, 'cells' => $this->summaryCells($summaries)];
        }

        return $rows;
    }

    /**
     * @param  array<string, list<array{label: string, value: mixed, html: string|Htmlable|null}>>  $summaries
     * @return list<array<string, mixed>>
     */
    private function summaryCells(array $summaries): array
    {
        return array_map(function (Column $column) use ($summaries): array {
            $heading = $column->headingData();

            return [
                'key' => $column->key(),
                'align' => $heading['align'],
                'label' => $this->plain($heading['label']),
                'visibleFrom' => $column->getVisibleFrom(),
                'entries' => $summaries[(string) $column->key()] ?? [],
            ];
        }, $this->result->tableColumns);
    }

    // ── 轉置 ───────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function transposedData(): array
    {
        $result = $this->result;
        $titleSetting = $this->table->config('recordTitle');
        $records = array_map(function (array $row) use ($titleSetting, $result): array {
            $title = match (true) {
                $titleSetting instanceof Closure => $titleSetting($row['record']),
                is_string($titleSetting) && $result->columnSet->has($titleSetting) => $result->columnSet->get($titleSetting)->resolveCell($row['record'], $row['key'], $row['index'], $result->columnSet),
                is_string($titleSetting) => data_get($row['record'], $titleSetting),
                default => $row['key'],
            };

            return ['key' => $row['key'], 'title' => $title instanceof Htmlable ? $title : e((string) $title)];
        }, $result->rows);

        $labels = $this->table->config('summaryLabels');
        $scopes = array_values(array_filter(['page', 'all'], static fn (string $scope): bool => ($result->summaries[$scope] ?? []) !== []));
        $grouped = $this->hasColumnGroups();
        $bodyRows = [];

        foreach ($result->tree as $node) {
            $leaves = $result->tableColumns === [] ? [] : array_values(array_filter(
                $this->tableLeaves($node),
                static fn (Column $c): bool => true,
            ));

            foreach ($leaves as $i => $column) {
                $heading = $column->headingData($this->sortContext($column));
                $bodyRows[] = [
                    'group' => $node instanceof ColumnGroup && $i === 0 ? ['label' => $node->getLabel(), 'rowspan' => count($leaves)] : null,
                    'inGroup' => $node instanceof ColumnGroup,
                    'column' => $heading,
                    'cells' => array_map(static fn (array $row): HtmlString => $column->resolveCell($row['record'], $row['key'], $row['index'], $result->columnSet), $result->rows),
                    'summaries' => array_map(static fn (string $scope): array => $result->summaries[$scope][(string) $column->key()] ?? [], $scopes),
                ];
            }
        }

        return [
            'records' => $records,
            'grouped' => $grouped,
            'summaryLabels' => array_map(static fn (string $scope): string => $labels[$scope], $scopes),
            'rows' => $bodyRows,
        ];
    }

    // ── 列排序（拖曳 records）────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    private function reorderData(): ?array
    {
        $config = $this->table->config('recordReorder');

        if ($config === null || $this->table->config('transposed')) {
            return null;
        }

        $result = $this->result;
        $paginator = $result->paginator;
        $active = $result->group === null
            && ($result->sortColumn === null || ($result->sortColumn === $config['column'] && $result->sortDirection === 'asc'))
            && ! $paginator instanceof CursorPaginatorContract;
        $offset = $paginator instanceof PaginatorContract ? max(0, (int) ($paginator->firstItem() ?? 1) - 1) : 0;

        return [
            'active' => $active,
            'formId' => $this->tableId.'-reorder',
            'keys' => array_map(static fn (array $row): int|string => $row['key'], $result->rows),
            'offset' => $offset,
            'binding' => LinkerAttributes::bind([[
                'call' => $config['method'],
                'on' => 'click',
                'args' => 'form',
                'extra' => array_merge($config['extra'], ['column' => $config['column']]),
                'prevent' => true,
            ]]),
        ];
    }

    // ── 分頁 ───────────────────────────────────────────────────────────────

    private function resolvePagination(PaginatorContract|CursorPaginatorContract|null $paginator): ?Pagination
    {
        $pagination = $this->table->config('pagination');

        if ($pagination instanceof Pagination) {
            return $pagination;
        }

        if ($paginator === null) {
            return null;
        }

        if ($pagination instanceof Closure) {
            $pagination = $pagination($paginator, $this->table);

            if (! $pagination instanceof Pagination) {
                throw new InvalidArgumentException('Table pagination Closure 必須回傳 Pagination。');
            }

            return $pagination;
        }

        return Pagination::make($paginator);
    }

    // ── 工具列 ─────────────────────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    private function toolbarData(): ?array
    {
        $table = $this->table;
        $result = $this->result;
        $state = $result->state;
        $toggleable = array_values(array_filter($result->allColumns, static fn (Column $column): bool => $column->isToggleable()));
        $perPageOptions = $table->config('perPageOptions');
        $hasPerPage = $result->perPage !== null && count($perPageOptions) > 1;
        $groups = $table->config('groups');
        $hasGroupSelect = count($groups) > 1 || (count($groups) === 1 && $table->config('defaultGroup') === null);
        $filters = $result->filters;
        $reorderColumns = $table->config('reorderableColumns') && ! $table->config('transposed');

        if (! $result->searchable && $filters === [] && $toggleable === [] && ! $hasPerPage && ! $hasGroupSelect && ! $reorderColumns) {
            return null;
        }

        $indicators = [];

        foreach ($filters as $filter) {
            $value = $result->filterValues[$filter->name()];

            if ($value === null) {
                continue;
            }

            $remaining = array_diff_key($state->filters, [$filter->name() => true]);
            // 「_」哨兵代表使用者已經操作過篩選，移除這一項後不該再套用預設值。
            $removeUrl = $table->urlFor($state->with(['filters' => ['_' => '1'] + $remaining]));

            foreach ($filter->indicators($value) as $label) {
                $indicators[] = ['label' => $label, 'removeUrl' => $removeUrl];
            }
        }

        $hasActive = $indicators !== [] || $state->search !== null;
        $pageName = $table->getPageName();
        $filterControls = array_map(fn (BaseFilter $filter): HtmlString => $filter->renderControl(
            $table->paramName('filters', $filter->name()),
            $this->tableId.'-filter-'.$filter->name(),
            $result->filterValues[$filter->name()],
            $result->filterInputs[$filter->name()] ?? null,
            $result->filterErrors[$filter->name()] ?? [],
        ), $filters);

        // 欄位選單依目前順序列出所有可切換或可排序的欄位。
        $menuColumns = [];

        foreach ($result->tree as $node) {
            foreach ($node instanceof ColumnGroup ? $table->activeLeaves($node, $result->shownToggleable, $state) : $node->leafColumns() as $column) {
                $menuColumns[(string) $column->key()] = $column;
            }
        }

        foreach ($toggleable as $column) {
            $menuColumns[(string) $column->key()] ??= $column;
        }

        return [
            'action' => $table->currentRequest()->url(),
            'searchable' => $result->searchable,
            'searchName' => $table->paramName('search'),
            'searchValue' => $state->search,
            'searchPlaceholder' => $table->config('searchPlaceholder'),
            'filterControls' => $filterControls,
            'filtersLayout' => $table->config('filtersLayout'),
            'filtersSentinelName' => $table->paramName('filters', '_'),
            'hasFilterErrors' => $result->filterErrors !== [],
            'activeFilterCount' => count(array_filter($result->filterValues, static fn (mixed $value): bool => $value !== null)),
            'indicators' => $indicators,
            'resetUrl' => $hasActive ? $table->urlFor($state->with(['search' => null, 'filters' => []])) : null,
            'hiddenInputs' => $this->hiddenInputs(array_merge(
                $table->wrapTableQuery(Arr::except($state->toQuery(), ['search', 'filters', 'per_page', ...($hasGroupSelect ? ['group'] : [])])),
                $table->foreignQuery([$pageName]),
            )),
            'perPage' => $hasPerPage ? $result->perPage : null,
            'perPageName' => $table->paramName('per_page'),
            'perPageOptions' => $perPageOptions,
            'groupSelect' => $hasGroupSelect ? [
                'name' => $table->paramName('group'),
                'current' => $result->group?->getName() ?? TableState::NO_GROUP,
                'options' => [TableState::NO_GROUP => '不分組'] + array_combine(
                    array_map(static fn ($g): string => $g->getName(), $groups),
                    array_map(static fn ($g): string => $g->getLabel(), $groups),
                ),
            ] : null,
            'menuColumns' => $toggleable === [] && ! $reorderColumns ? [] : array_map(static fn (Column $column): array => [
                'key' => $column->key(),
                'label' => $column->getLabel(),
                'toggleable' => $column->isToggleable(),
                'checked' => ! $column->isToggleable() || in_array($column->key(), $result->shownToggleable, true),
            ], array_values($menuColumns)),
            'reorderColumns' => $reorderColumns,
            'columnsName' => $table->paramName('columns').'[]',
            'columnsHiddenInputs' => $this->hiddenInputs(array_merge(
                $table->wrapTableQuery(Arr::except($state->toQuery(), ['columns'])),
                $table->foreignQuery([$pageName]),
            )),
        ];
    }

    /**
     * 把巢狀 query 陣列攤平成 hidden input。
     *
     * @param  array<int|string, mixed>  $query
     * @return list<array{name: string, value: string}>
     */
    private function hiddenInputs(array $query, ?string $prefix = null): array
    {
        $inputs = [];

        foreach ($query as $key => $value) {
            $name = $prefix === null ? (string) $key : $prefix.'['.(is_int($key) ? '' : $key).']';

            if (is_array($value)) {
                array_push($inputs, ...$this->hiddenInputs($value, $name));
            } elseif (is_scalar($value)) {
                $inputs[] = ['name' => $name, 'value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value];
            }
        }

        return $inputs;
    }

    // ── 工具 ───────────────────────────────────────────────────────────────

    /** @return list<Column> */
    private function tableLeaves(Contracts\TableColumnNode $node): array
    {
        $keys = array_flip(array_map(static fn (Column $c): string => (string) $c->key(), $this->result->tableColumns));
        $leaves = $node instanceof ColumnGroup
            ? $this->table->activeLeaves($node, $this->result->shownToggleable, $this->result->state)
            : $node->leafColumns();

        return array_values(array_filter($leaves, static fn (Column $c): bool => isset($keys[(string) $c->key()])));
    }

    private function hasColumnGroups(): bool
    {
        foreach ($this->result->tree as $node) {
            if ($node instanceof ColumnGroup && $this->tableLeaves($node) !== []) {
                return true;
            }
        }

        return false;
    }

    private function hasColspan(): bool
    {
        foreach ($this->result->tableColumns as $column) {
            if ($column->hasColspan()) {
                return true;
            }
        }

        return false;
    }

    private function plain(mixed $label): string
    {
        return trim(html_entity_decode(strip_tags($label instanceof Htmlable ? $label->toHtml() : (string) $label), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
