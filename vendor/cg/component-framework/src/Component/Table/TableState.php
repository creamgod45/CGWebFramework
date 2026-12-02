<?php

namespace Cg\ComponentFramework\Component\Table;

use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Table 的查詢狀態：搜尋、排序、篩選、每頁筆數與可切換欄位。
 *
 * 狀態只從 query string 讀，因此每一種狀態都有真實 URL，可加入書籤、
 * 可分享，無 JavaScript 也能操作。這裡只做「形狀」清理（型別、長度、
 * asc/desc）；欄位是否可排序、篩選值是否在選項內，由 Table 對照宣告檢查。
 */
final class TableState
{
    public const MAX_SEARCH_LENGTH = 200;

    public const NO_GROUP = '-';

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>|null  $columns  null＝沒有送出欄位設定，使用預設
     * @param  list<string>|null  $order  使用者拖曳後的欄位順序；null＝宣告順序
     * @param  string|null  $group  分組欄位；NO_GROUP＝使用者選了「不分組」，null＝使用預設分組
     */
    public function __construct(
        public readonly ?string $search = null,
        public readonly ?string $sortColumn = null,
        public readonly ?string $sortDirection = null,
        public readonly array $filters = [],
        public readonly ?int $perPage = null,
        public readonly ?array $columns = null,
        public readonly ?array $order = null,
        public readonly ?string $group = null,
    ) {
        if ($sortDirection !== null && ! in_array($sortDirection, Column::SORT_DIRECTIONS, true)) {
            throw new InvalidArgumentException('TableState sortDirection 只接受 asc、desc 或 null。');
        }
    }

    public static function fromRequest(Request $request, ?string $identifier = null): self
    {
        $input = $identifier === null ? $request->query() : $request->query($identifier);

        return self::fromArray(is_array($input) ? $input : []);
    }

    /** @param  array<string, mixed>  $input */
    public static function fromArray(array $input): self
    {
        $search = self::string($input['search'] ?? null);
        $search = $search === null ? null : mb_substr($search, 0, self::MAX_SEARCH_LENGTH);
        $sort = self::string($input['sort'] ?? null);
        $direction = self::string($input['direction'] ?? null);
        $direction = in_array($direction, Column::SORT_DIRECTIONS, true) ? $direction : null;
        $perPage = $input['per_page'] ?? null;
        $perPage = is_string($perPage) && ctype_digit($perPage) || is_int($perPage) ? (int) $perPage : null;
        $filters = is_array($input['filters'] ?? null) ? $input['filters'] : [];
        $columns = null;

        if (array_key_exists('columns', $input) && is_array($input['columns'])) {
            // 表單永遠帶一個空字串哨兵，讓「全部取消勾選」與「沒送出」可以區分。
            $columns = array_values(array_filter(
                $input['columns'],
                static fn (mixed $column): bool => is_string($column) && $column !== '',
            ));
        }

        $order = null;

        if (is_array($input['order'] ?? null)) {
            $order = array_values(array_unique(array_filter(
                $input['order'],
                static fn (mixed $key): bool => is_string($key) && preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/', $key) === 1,
            )));
        }

        return new self(
            search: $search,
            sortColumn: $sort,
            sortDirection: $sort === null ? null : ($direction ?? 'asc'),
            filters: array_filter($filters, static fn (mixed $key): bool => is_string($key), ARRAY_FILTER_USE_KEY),
            perPage: $perPage,
            columns: $columns,
            order: $order === [] ? null : $order,
            group: self::string($input['group'] ?? null),
        );
    }

    public function filter(string $name): mixed
    {
        return $this->filters[$name] ?? null;
    }

    /** 轉回 query 陣列（不含 identifier 外層）。空值不輸出，URL 保持乾淨。 */
    public function toQuery(): array
    {
        return array_filter([
            'search' => $this->search,
            'sort' => $this->sortColumn,
            'direction' => $this->sortColumn === null ? null : $this->sortDirection,
            'filters' => $this->filters === [] ? null : $this->filters,
            'per_page' => $this->perPage,
            'columns' => $this->columns === null ? null : ['', ...$this->columns],
            'order' => $this->order,
            'group' => $this->group,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /** @param  array<string, mixed>  $changes */
    public function with(array $changes): self
    {
        $values = [
            'search' => $this->search,
            'sortColumn' => $this->sortColumn,
            'sortDirection' => $this->sortDirection,
            'filters' => $this->filters,
            'perPage' => $this->perPage,
            'columns' => $this->columns,
            'order' => $this->order,
            'group' => $this->group,
        ];

        foreach ($changes as $key => $value) {
            if (! array_key_exists($key, $values)) {
                throw new InvalidArgumentException("TableState 沒有 [{$key}] 欄位。");
            }

            $values[$key] = $value;
        }

        return new self(...$values);
    }

    private static function string(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
