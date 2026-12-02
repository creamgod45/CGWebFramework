<?php

namespace Cg\ComponentFramework\Component\Table\Source;

use Cg\ComponentFramework\Component\Table\Column;
use Cg\ComponentFramework\Component\Table\ColumnSet;
use Closure;
use Illuminate\Contracts\Pagination\CursorPaginator as CursorPaginatorContract;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\Cursor;
use InvalidArgumentException;
use Throwable;

/**
 * 資料庫查詢資料源：Eloquent Builder、Relation 與 Query Builder。
 *
 * 建構時會 clone 傳入的查詢，所以 Table 加上的搜尋、篩選、排序與分頁
 * 不會回寫到呼叫端手上的 Builder。
 *
 * Eloquent 的點號欄位（customer.name）會辨識成關聯：搜尋與篩選走 whereHas，
 * 排序走 withAggregate 子查詢，也會自動 eager load 以避免 N+1。
 * Query Builder 沒有關聯概念，點號欄位維持 table.column 的原意。
 */
final class QuerySource extends TableSource
{
    private EloquentBuilder|Relation|QueryBuilder $query;

    /** 排序中用了 select alias（關聯排序、關聯聚合），cursor 分頁無法以 alias 做 WHERE。 */
    private bool $ordersByAlias = false;

    /** 合法游標只含排序欄位的值，遠小於此；過長直接視為無效，避免解碼大量資料。 */
    private const MAX_CURSOR_LENGTH = 4096;

    public function __construct(EloquentBuilder|Relation|QueryBuilder $query)
    {
        $this->query = clone $query;
    }

    public function query(): EloquentBuilder|Relation|QueryBuilder
    {
        return $this->query;
    }

    public function modify(Closure $callback): void
    {
        $result = $callback($this->query);

        if ($result instanceof EloquentBuilder || $result instanceof Relation || $result instanceof QueryBuilder) {
            $this->query = $result;
        }
    }

    public function search(array $columns, string $search, ?ColumnSet $set = null): void
    {
        foreach ($columns as $column) {
            if ($column->getSearchQueryCallback() === null && $column->getDatabaseAttribute() === null && $column->hasFormula()) {
                throw new InvalidArgumentException("公式欄位 [{$column->key()}] 無法在資料庫搜尋；請用 searchable([...]) 指定實際欄位或改用記憶體資料源。");
            }

            if ($column->getRelationAggregate() !== null && $column->getSearchQueryCallback() === null) {
                throw new InvalidArgumentException("關聯聚合欄位 [{$column->key()}] 無法搜尋；請用 searchUsing() 自訂。");
            }
        }

        $operator = $this->likeOperator();

        $this->query->where(function ($query) use ($columns, $search, $operator): void {
            foreach ($columns as $column) {
                $callback = $column->getSearchQueryCallback();

                if ($callback !== null) {
                    // 與 Filament 相同：callback 收到的是外層 where 群組，應使用 orWhere。
                    $callback($query, $search);

                    continue;
                }

                foreach ($column->getSearchAttributes() as $attribute) {
                    self::constrain(
                        $query,
                        $attribute,
                        static fn ($inner, string $column) => $inner->where($column, $operator, "%{$search}%"),
                        'or',
                    );
                }
            }
        });
    }

    public function sort(Column|string $column, string $direction, ?ColumnSet $set = null): void
    {
        if ($column instanceof Column && $column->hasFormula() && $column->getSortQueryCallback() === null) {
            throw new InvalidArgumentException("公式欄位 [{$column->key()}] 無法在資料庫排序；請用 sortUsing()／sortAttribute() 或改用記憶體資料源。");
        }

        if ($column instanceof Column && $column->getRelationAggregate() !== null) {
            $this->ordersByAlias = true;
        }

        $base = $this->baseQuery();
        $existing = $base->orders ?? [];
        $base->orders = null;

        // 使用者選的排序放最前面，原查詢自帶的 orderBy 留作次要排序。
        if ($column instanceof Column && $column->getSortQueryCallback() !== null) {
            ($column->getSortQueryCallback())($this->query, $direction);
        } else {
            $this->orderByAttribute(
                $column instanceof Column ? $column->getSortAttribute() : $column,
                $direction,
            );
        }

        $base->orders = array_merge($base->orders ?? [], $existing) ?: null;
    }

    public function filter(?Closure $query, ?Closure $record, string $label): void
    {
        if ($query === null) {
            throw new InvalidArgumentException(
                "篩選器 [{$label}] 只提供記憶體比對，查詢資料源需要 query() 或 field()。"
            );
        }

        // 每個篩選器包成獨立 where 群組，避免 orWhere 洩漏到其他條件。
        $this->query->where(static function ($inner) use ($query): void {
            $query($inner);
        });
    }

    /** @param  list<string>  $attributes */
    public function eagerLoad(array $attributes): void
    {
        $builder = $this->eloquentBuilder();

        if ($builder === null) {
            return;
        }

        $paths = [];

        foreach ($attributes as $attribute) {
            $resolved = self::relationPath($builder, $attribute);

            if ($resolved !== null) {
                $paths[$resolved[0]] = true;
            }
        }

        if ($paths !== []) {
            $this->query->with(array_keys($paths));
        }
    }

    public function get(): iterable
    {
        return $this->query->get();
    }

    public function paginate(int $perPage, string $pageName, string $mode = 'length', mixed $page = null): PaginatorContract|CursorPaginatorContract
    {
        return match ($mode) {
            'simple' => $this->query->simplePaginate($perPage, ['*'], $pageName, self::pageNumber($page)),
            'cursor' => $this->cursorPaginate($perPage, $pageName, $page),
            default => $this->query->paginate($perPage, ['*'], $pageName, self::pageNumber($page)),
        };
    }

    /**
     * 對已篩選、尚未分頁的查詢做聚合（不載入紀錄）。
     */
    public function aggregate(string $function, string $attribute): mixed
    {
        $builder = $this->eloquentBuilder();

        if ($builder !== null && self::relationPath($builder, $attribute) !== null) {
            throw new InvalidArgumentException("關聯欄位 [{$attribute}] 無法直接在資料庫彙總；請改用 ->page()。");
        }

        // toBase() 會套用 global scope（例如 SoftDeletes）；clone 後清掉排序與分頁。
        $query = clone ($this->query instanceof QueryBuilder ? $this->query : $this->query->toBase());
        $query->reorder();
        $query->limit = null;
        $query->offset = null;

        return match ($function) {
            'count' => $query->count($attribute),
            'sum' => $query->sum($attribute) + 0,
            'avg' => ($avg = $query->avg($attribute)) === null ? null : $avg + 0,
            'min' => $query->min($attribute),
            'max' => $query->max($attribute),
            default => throw new InvalidArgumentException("不支援的聚合 [{$function}]。"),
        };
    }

    /**
     * 套用欄位宣告的關聯聚合（counts、sum、avg…），結果放在欄位 key 上。
     *
     * @param  list<Column>  $columns
     */
    public function applyRelationAggregates(array $columns): void
    {
        foreach ($columns as $column) {
            $aggregate = $column->getRelationAggregate();

            if ($aggregate === null) {
                continue;
            }

            if ($this->eloquentBuilder() === null) {
                throw new InvalidArgumentException("Column [{$column->key()}] 的關聯聚合只適用 Eloquent 資料源。");
            }

            $this->query->withAggregate(
                $aggregate['relation'].' as '.$column->key(),
                $aggregate['column'] ?? '*',
                $aggregate['function'],
            );
        }
    }

    private function cursorPaginate(int $perPage, string $cursorName, mixed $encoded): CursorPaginatorContract
    {
        if ($this->ordersByAlias) {
            throw new InvalidArgumentException('cursor 分頁無法搭配關聯排序或關聯聚合排序；請改用 simple 分頁或 sortUsing()。');
        }

        $builder = $this->eloquentBuilder();

        // 游標需要唯一且穩定的排序；排序欄位可能重複，補上主鍵當最後的 tie-breaker。
        if ($builder !== null) {
            $key = $builder->getModel()->getQualifiedKeyName();
            $orders = $this->baseQuery()->orders ?? [];
            $hasKey = array_filter($orders, static fn (array $order): bool => in_array($order['column'] ?? null, [$key, $builder->getModel()->getKeyName()], true));

            if ($hasKey === []) {
                $this->query->orderBy($key);
            }
        }

        // 一定傳 Cursor 或字串：傳 null 時 Laravel 會改從全域 request 讀游標，繞過 Table::request()。
        // 空字串解碼失敗會被 Laravel 視為「沒有游標」，也就是第一頁。
        return $this->query->cursorPaginate($perPage, ['*'], $cursorName, $this->validCursor($encoded) ?? '');
    }

    /**
     * 游標來自 query string，使用者可任意竄改。值本來就以 binding 傳入查詢，不會注入 SQL；
     * 這裡擋的是會讓 Laravel 丟例外（500）的內容：缺少排序欄位、null、陣列等非純量值。
     * 不合格的游標一律視為第一頁。
     */
    private function validCursor(mixed $encoded): ?Cursor
    {
        $cursor = is_string($encoded) && strlen($encoded) <= self::MAX_CURSOR_LENGTH ? Cursor::fromEncoded($encoded) : null;

        if ($cursor === null) {
            return null;
        }

        // Laravel 的 PHPDoc 宣稱是 bool，實際上是 JSON 解出來的任意值，從原始陣列取出再檢查。
        $parameters = $cursor->toArray();
        $pointsToNextItems = $parameters['_pointsToNextItems'] ?? null;
        unset($parameters['_pointsToNextItems']);

        if (! is_bool($pointsToNextItems)) {
            return null;
        }

        foreach ($parameters as $value) {
            if (! is_scalar($value)) {
                return null;
            }
        }

        $base = $this->baseQuery();
        $orders = array_filter($base->unionOrders ?: ($base->orders ?? []), static fn (array $order): bool => isset($order['direction']));

        foreach ($orders as $order) {
            $column = $order['column'] ?? null;

            if (! is_string($column) || ! array_key_exists($column, $parameters)) {
                return null;
            }
        }

        return $cursor;
    }

    /**
     * 對 $attribute 套用條件；Eloquent 關聯路徑會自動包成 whereHas。
     *
     * @param  Closure(mixed $query, string $column): mixed  $constraint
     */
    public static function constrain(mixed $query, string $attribute, Closure $constraint, string $boolean = 'and'): void
    {
        $builder = $query instanceof Relation ? $query->getQuery() : $query;
        $resolved = $builder instanceof EloquentBuilder ? self::relationPath($builder, $attribute) : null;

        if ($resolved !== null) {
            [$relation, $column] = $resolved;
            $method = $boolean === 'or' ? 'orWhereHas' : 'whereHas';
            $query->{$method}($relation, static fn ($related) => $constraint($related, $column));

            return;
        }

        if ($boolean === 'or') {
            $query->orWhere(static fn ($inner) => $constraint($inner, $attribute));

            return;
        }

        $constraint($query, $attribute);
    }

    /**
     * 「customer.address.city」→ ['customer.address', 'city']；不是關聯就回傳 null。
     *
     * @return array{0: string, 1: string}|null
     */
    public static function relationPath(EloquentBuilder $builder, string $attribute): ?array
    {
        if (! str_contains($attribute, '.')) {
            return null;
        }

        $segments = explode('.', $attribute);
        $column = array_pop($segments);
        $model = $builder->getModel();

        foreach ($segments as $segment) {
            $related = self::related($model, $segment);

            if ($related === null) {
                return null;
            }

            $model = $related;
        }

        return [implode('.', $segments), $column];
    }

    private static function related(Model $model, string $name): ?Model
    {
        if (! $model->isRelation($name)) {
            return null;
        }

        try {
            $relation = $model->{$name}();
        } catch (Throwable) {
            return null;
        }

        return $relation instanceof Relation ? $relation->getRelated() : null;
    }

    private function orderByAttribute(string $attribute, string $direction): void
    {
        $builder = $this->eloquentBuilder();
        $resolved = $builder === null ? null : self::relationPath($builder, $attribute);

        if ($resolved === null) {
            $this->query->orderBy($attribute, $direction);

            return;
        }

        [$relation, $column] = $resolved;
        $this->ordersByAlias = true;

        if (str_contains($relation, '.')) {
            throw new InvalidArgumentException(
                "巢狀關聯排序 [{$attribute}] 請使用 Column::sortUsing() 自訂。"
            );
        }

        // 以子查詢聚合排序，不用 join，主表欄位與分頁計數都不受影響。
        $function = $direction === 'desc' ? 'max' : 'min';
        $alias = "cg_sort_{$relation}_{$column}";
        $this->query->withAggregate($relation.' as '.$alias, $column, $function);
        $this->query->orderBy($alias, $direction);
    }

    private function eloquentBuilder(): ?EloquentBuilder
    {
        return match (true) {
            $this->query instanceof Relation => $this->query->getQuery(),
            $this->query instanceof EloquentBuilder => $this->query,
            default => null,
        };
    }

    private function baseQuery(): QueryBuilder
    {
        return match (true) {
            $this->query instanceof Relation => $this->query->getBaseQuery(),
            $this->query instanceof EloquentBuilder => $this->query->getQuery(),
            default => $this->query,
        };
    }

    private function likeOperator(): string
    {
        $connection = $this->baseQuery()->getConnection();

        return $connection instanceof Connection && $connection->getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }
}
