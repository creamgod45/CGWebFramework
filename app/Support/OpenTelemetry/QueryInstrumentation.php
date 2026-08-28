<?php

declare(strict_types=1);

namespace App\Support\OpenTelemetry;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Str;
use Keepsuit\LaravelOpenTelemetry\Facades\Tracer;
use Keepsuit\LaravelOpenTelemetry\Instrumentation\QueryInstrumentation as BaseQueryInstrumentation;
use OpenTelemetry\SemConv\Attributes\DbAttributes;
use OpenTelemetry\SemConv\Attributes\ServerAttributes;
use Stringable;

/**
 * 專案版 SQL instrumentation。
 *
 * 相對於套件內建版本補了三件事：
 *
 * 1. 不再只認 SELECT/INSERT/UPDATE/DELETE。內建版本會把開頭不是這四個字的語句
 *    直接丟掉，導致 WITH (CTE)、EXEC (stored procedure)、MERGE、SHOW、DDL、
 *    交易語句全部沒有 span，這個黑洞不能留。
 * 2. 可選擇性記錄 bindings（預設關閉）。內建版本只送出帶 ? 佔位符的 SQL，
 *    無法直接重跑；開啟後會以 db.query.parameter.{index} 記錄實際參數值。
 * 3. SQL 截斷長度可設定（內建固定 500 字）。
 *
 * @phpstan-type Options array{
 *     enabled?: bool,
 *     record_bindings?: bool,
 *     max_query_length?: int,
 *     max_recorded_bindings?: int,
 *     max_binding_length?: int,
 * }
 */
final class QueryInstrumentation extends BaseQueryInstrumentation
{
    /**
     * 記錄 bindings 會把實際參數值送進 tracing 後端，
     * 其中可能包含帳號、密碼等個資或機敏資料。
     * 僅在本機除錯時開啟，正式環境維持關閉。
     */
    private bool $recordBindings = false;

    private int $maxQueryLength = 500;

    private int $maxRecordedBindings = 50;

    private int $maxBindingLength = 200;

    /**
     * @param  Options  $options
     */
    public function register(array $options): void
    {
        $this->recordBindings = (bool) ($options['record_bindings'] ?? false);
        $this->maxQueryLength = (int) ($options['max_query_length'] ?? 500);
        $this->maxRecordedBindings = (int) ($options['max_recorded_bindings'] ?? 50);
        $this->maxBindingLength = (int) ($options['max_binding_length'] ?? 200);

        parent::register($options);
    }

    public function recordQuery(QueryExecuted $event): void
    {
        if (! Tracer::traceStarted()) {
            return;
        }

        $operationName = $this->resolveOperationName($event->sql);

        $sharedAttributes = $this->sharedTraceMetricAttributes($event, $operationName);

        $this->recordTraceSpan($event, $operationName, $sharedAttributes);
        $this->recordOperationDurationMetric($event, $sharedAttributes);
    }

    /**
     * bindings 只掛在 span 上，不能進 metric attributes，
     * 否則 histogram 的 cardinality 會直接爆掉。
     *
     * @param  array<non-empty-string, bool|int|float|string|array|null>  $attributes
     */
    protected function recordTraceSpan(QueryExecuted $event, string $operationName, array $attributes): void
    {
        parent::recordTraceSpan($event, $operationName, array_merge($attributes, $this->bindingAttributes($event)));
    }

    /**
     * @return array<non-empty-string, bool|int|float|string|array|null>
     */
    protected function sharedTraceMetricAttributes(QueryExecuted $event, string $operationName): array
    {
        return [
            DbAttributes::DB_SYSTEM_NAME => $event->connection->getDriverName(),
            DbAttributes::DB_NAMESPACE => $event->connection->getDatabaseName(),
            DbAttributes::DB_OPERATION_NAME => $operationName,
            DbAttributes::DB_QUERY_TEXT => Str::limit($event->sql, $this->maxQueryLength),
            ServerAttributes::SERVER_ADDRESS => $event->connection->getConfig('host'),
            ServerAttributes::SERVER_PORT => $event->connection->getConfig('port'),
            'db.connection_name' => $event->connectionName,
        ];
    }

    /**
     * 取語句的第一個關鍵字當 operation name。
     *
     * 刻意不使用白名單：任何合法的 SQL 關鍵字都放行，避免再次出現
     * 「開頭關鍵字沒被列到就整筆消失」的問題。無法辨識的一律歸為 OTHER，
     * 以免 span name 變成高 cardinality 的自由字串。
     */
    private function resolveOperationName(string $sql): string
    {
        $firstToken = (string) Str::of($sql)
            ->ltrim("( \t\n\r\0\x0B")
            ->before(' ')
            ->before('(')
            ->trim()
            ->upper();

        return preg_match('/^[A-Z][A-Z_]{1,15}$/', $firstToken) === 1
            ? $firstToken
            : 'OTHER';
    }

    /**
     * @return array<non-empty-string, string>
     */
    private function bindingAttributes(QueryExecuted $event): array
    {
        if (! $this->recordBindings || $event->bindings === []) {
            return [];
        }

        $attributes = [];
        $index = 0;

        foreach ($event->bindings as $key => $binding) {
            if ($index >= $this->maxRecordedBindings) {
                $attributes['db.query.parameter.truncated'] = 'true';

                break;
            }

            $attributes['db.query.parameter.'.$key] = $this->stringifyBinding($binding);
            $index++;
        }

        return $attributes;
    }

    private function stringifyBinding(mixed $binding): string
    {
        $value = match (true) {
            $binding === null => 'null',
            is_bool($binding) => $binding ? 'true' : 'false',
            $binding instanceof DateTimeInterface => $binding->format('Y-m-d H:i:s.u'),
            $binding instanceof BackedEnum => (string) $binding->value,
            $binding instanceof Stringable => (string) $binding,
            is_scalar($binding) => (string) $binding,
            default => get_debug_type($binding),
        };

        return Str::limit($value, $this->maxBindingLength);
    }
}
