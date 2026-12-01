<?php

namespace App\Component\Table\Source;

use App\Component\Table\Column;
use Closure;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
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

    public function __construct(EloquentBuilder|Relation|QueryBuilder $query)
    {
        $this->query = clone $query;
    }

    public function query(): EloquentBuilder|Relation|QueryBuilder
    {
        return $this->query;
    }

    public function search(array $columns, string $search): void
    {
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

    public function sort(Column|string $column, string $direction): void
    {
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

    public function paginate(int $perPage, string $pageName, bool $simple = false): PaginatorContract
    {
        return $simple
            ? $this->query->simplePaginate($perPage, ['*'], $pageName)
            : $this->query->paginate($perPage, ['*'], $pageName);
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
