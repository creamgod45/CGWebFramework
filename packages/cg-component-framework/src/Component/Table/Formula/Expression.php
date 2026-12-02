<?php

namespace Cg\ComponentFramework\Component\Table\Formula;

use Closure;
use Stringable;

/**
 * 類 Excel 公式：解析成 AST 後以白名單函式求值，沒有 eval、沒有任意 PHP 呼叫。
 *
 *   =price * qty
 *   =IF(qty >= 10, price * qty * 0.9, price * qty)
 *   =ROUND([customer.discount] * total, 2)
 *   =SUM(subtotal) / COUNT(subtotal)            ← 彙總情境，參照解析為整欄的值
 *   ="#" & number & " (" & UPPER(status) & ")"
 *
 * 參照：欄位 key 直接寫（可含點號），或用 [方括號] 包住任意 key。
 * 運算子優先序（低→高）：比較（= <> != < > <= >=）、& 串接、+ -、* /、^（右結合）、
 * 一元 + -、後綴 %。字串用雙引號，"" 表示一個引號。
 */
final class Expression
{
    public const FUNCTIONS = [
        'IF', 'IFS', 'AND', 'OR', 'NOT', 'IFNULL', 'COALESCE', 'ISBLANK',
        'ROUND', 'FLOOR', 'CEILING', 'ABS', 'MOD', 'POWER', 'SQRT',
        'SUM', 'AVG', 'AVERAGE', 'COUNT', 'COUNTA', 'MIN', 'MAX',
        'CONCAT', 'UPPER', 'LOWER', 'LEN', 'TRIM', 'LEFT', 'RIGHT',
    ];

    /** @var array<string, self> */
    private static array $cache = [];

    /** @var list<array{0: string, 1: mixed}> */
    private array $tokens = [];

    private int $position = 0;

    /** @param array<int|string, mixed> $ast */
    private function __construct(public readonly string $source, private array $ast = []) {}

    public static function parse(string $formula): self
    {
        if (isset(self::$cache[$formula])) {
            return self::$cache[$formula];
        }

        $source = ltrim(trim($formula), '=');

        if (trim($source) === '') {
            throw FormulaException::syntax('公式不可為空。');
        }

        if (strlen($source) > 2000) {
            throw FormulaException::syntax('公式長度不可超過 2000 字元。');
        }

        $expression = new self($formula);
        $expression->tokens = self::tokenize($source);
        $expression->ast = $expression->parseComparison();

        if ($expression->peek()[0] !== 'end') {
            throw FormulaException::syntax("公式有多餘的內容：「{$expression->peek()[1]}」。");
        }

        $expression->tokens = [];

        if (count(self::$cache) > 500) {
            self::$cache = [];
        }

        return self::$cache[$formula] = $expression;
    }

    /** @return list<string> 公式用到的所有參照，可用於檢查未知欄位 */
    public function references(): array
    {
        $references = [];
        $walk = function (array $node) use (&$walk, &$references): void {
            $children = match ($node[0]) {
                'unary' => [$node[2]],
                'pct' => [$node[1]],
                'bin' => [$node[2], $node[3]],
                'call' => $node[2],
                default => [],
            };

            if ($node[0] === 'ref') {
                $references[$node[1]] = true;
            }

            foreach ($children as $child) {
                $walk($child);
            }
        };
        $walk($this->ast);

        return array_keys($references);
    }

    /**
     * @param  Closure(string $reference): mixed  $resolve  列情境回傳純量；彙總情境回傳整欄的 list
     */
    public function evaluate(Closure $resolve): mixed
    {
        return $this->node($this->ast, $resolve);
    }

    /** @param array<int|string, mixed> $node */
    private function node(array $node, Closure $resolve): mixed
    {
        return match ($node[0]) {
            'num', 'str', 'bool' => $node[1],
            'ref' => $resolve($node[1]),
            'pct' => self::number($this->node($node[1], $resolve)) / 100,
            'unary' => $node[1] === '-'
                ? -self::number($this->node($node[2], $resolve))
                : self::number($this->node($node[2], $resolve)),
            'bin' => $this->binary($node[1], $this->node($node[2], $resolve), $this->node($node[3], $resolve)),
            'call' => $this->call($node[1], $node[2], $resolve),
            default => throw FormulaException::syntax('未知的公式節點。'),
        };
    }

    private function binary(string $operator, mixed $left, mixed $right): mixed
    {
        if ($operator === '&') {
            return self::text($left).self::text($right);
        }

        if (in_array($operator, ['=', '<>', '!=', '<', '>', '<=', '>='], true)) {
            return self::compare($operator, $left, $right);
        }

        $a = self::number($left);
        $b = self::number($right);

        return match ($operator) {
            '+' => $a + $b,
            '-' => $a - $b,
            '*' => $a * $b,
            '/' => $b == 0 ? throw new FormulaException('#DIV/0!', '除以零。') : $a / $b,
            '^' => $a ** $b,
            default => throw FormulaException::syntax("未知的運算子 {$operator}。"),
        };
    }

    /** @param list<array<int|string, mixed>> $arguments */
    private function call(string $name, array $arguments, Closure $resolve): mixed
    {
        // 短路求值：IF 不計算沒被選到的分支（例如 IF(qty=0, 0, total/qty)）。
        if ($name === 'IF') {
            $this->arity($name, $arguments, 2, 3);
            $branch = self::truthy($this->node($arguments[0], $resolve)) ? 1 : 2;

            return isset($arguments[$branch]) ? $this->node($arguments[$branch], $resolve) : false;
        }

        if ($name === 'IFS') {
            if ($arguments === [] || count($arguments) % 2 !== 0) {
                throw FormulaException::value('IFS 需要成對的條件與結果。');
            }

            for ($i = 0; $i < count($arguments); $i += 2) {
                if (self::truthy($this->node($arguments[$i], $resolve))) {
                    return $this->node($arguments[$i + 1], $resolve);
                }
            }

            return null;
        }

        if ($name === 'IFNULL' || $name === 'COALESCE') {
            foreach ($arguments as $argument) {
                $value = $this->node($argument, $resolve);

                if ($value !== null && $value !== '') {
                    return $value;
                }
            }

            return null;
        }

        $values = array_map(fn (array $argument): mixed => $this->node($argument, $resolve), $arguments);
        $flat = self::flatten($values);
        $numbers = static fn (): array => array_map(
            self::number(...),
            array_values(array_filter($flat, static fn (mixed $value): bool => $value !== null && $value !== '')),
        );

        return match ($name) {
            'AND' => array_reduce($flat, static fn (bool $carry, mixed $v): bool => $carry && self::truthy($v), true),
            'OR' => array_reduce($flat, static fn (bool $carry, mixed $v): bool => $carry || self::truthy($v), false),
            'NOT' => ! self::truthy($this->single($name, $values)),
            'ISBLANK' => in_array($this->single($name, $values), [null, ''], true),
            'ROUND' => round(self::number($values[0] ?? null), (int) self::number($values[1] ?? 0)),
            'FLOOR' => floor(self::number($this->single($name, $values))),
            'CEILING' => ceil(self::number($this->single($name, $values))),
            'ABS' => abs(self::number($this->single($name, $values))),
            'SQRT' => self::number($this->single($name, $values)) < 0
                ? throw FormulaException::value('SQRT 不接受負數。')
                : sqrt(self::number($values[0])),
            'MOD' => self::number($values[1] ?? 0) == 0
                ? throw new FormulaException('#DIV/0!', 'MOD 除以零。')
                : fmod(self::number($values[0] ?? 0), self::number($values[1])),
            'POWER' => self::number($values[0] ?? 0) ** self::number($values[1] ?? 1),
            'SUM' => array_sum($numbers()),
            'AVG', 'AVERAGE' => ($n = $numbers()) === [] ? throw new FormulaException('#DIV/0!', 'AVERAGE 沒有數值。') : array_sum($n) / count($n),
            'COUNT' => count(array_filter($flat, static fn (mixed $v): bool => is_int($v) || is_float($v) || (is_string($v) && is_numeric($v)))),
            'COUNTA' => count(array_filter($flat, static fn (mixed $v): bool => $v !== null && $v !== '')),
            'MIN' => ($n = $numbers()) === [] ? 0 : min($n),
            'MAX' => ($n = $numbers()) === [] ? 0 : max($n),
            'CONCAT' => implode('', array_map(self::text(...), $flat)),
            'UPPER' => mb_strtoupper(self::text($this->single($name, $values))),
            'LOWER' => mb_strtolower(self::text($this->single($name, $values))),
            'TRIM' => trim(self::text($this->single($name, $values))),
            'LEN' => mb_strlen(self::text($this->single($name, $values))),
            'LEFT' => mb_substr(self::text($values[0] ?? ''), 0, (int) self::number($values[1] ?? 1)),
            'RIGHT' => mb_substr(self::text($values[0] ?? ''), -max(1, (int) self::number($values[1] ?? 1))),
            default => throw new FormulaException('#NAME?', "未知函式 {$name}。"),
        };
    }

    /** @param list<mixed> $values */
    private function single(string $name, array $values): mixed
    {
        if (count($values) !== 1 || is_array($values[0])) {
            throw FormulaException::value("{$name} 需要一個值。");
        }

        return $values[0];
    }

    /** @param list<array<int|string, mixed>> $arguments */
    private function arity(string $name, array $arguments, int $min, int $max): void
    {
        if (count($arguments) < $min || count($arguments) > $max) {
            throw FormulaException::value("{$name} 需要 {$min} 到 {$max} 個參數。");
        }
    }

    // ── 型別轉換（Excel 寬鬆語意，但非數值字串做算術一律 #VALUE!）──────────────

    public static function number(mixed $value): int|float
    {
        return match (true) {
            $value === null, $value === '' => 0,
            is_bool($value) => $value ? 1 : 0,
            is_int($value), is_float($value) => $value,
            is_string($value) && is_numeric(trim($value)) => trim($value) + 0,
            $value instanceof \BackedEnum && is_int($value->value) => $value->value,
            is_array($value) => throw FormulaException::value('這裡需要單一值，請用 SUM、AVG 等彙總函式處理整欄。'),
            default => throw FormulaException::value('「'.self::text($value).'」不是數值。'),
        };
    }

    public static function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => (string) (int) $value,
            is_scalar($value), $value instanceof Stringable => (string) $value,
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            is_array($value) => throw FormulaException::value('這裡需要單一值，請用彙總函式處理整欄。'),
            default => throw FormulaException::value('無法轉成文字：'.get_debug_type($value).'。'),
        };
    }

    public static function truthy(mixed $value): bool
    {
        return match (true) {
            is_bool($value) => $value,
            is_string($value) && ! is_numeric($value) => in_array(strtoupper($value), ['TRUE', 'YES', 'Y'], true),
            default => self::number($value) != 0,
        };
    }

    private static function compare(string $operator, mixed $left, mixed $right): bool
    {
        $numeric = static fn (mixed $v): bool => $v === null || is_int($v) || is_float($v) || is_bool($v)
            || (is_string($v) && is_numeric(trim($v)));

        if ($numeric($left) && $numeric($right)) {
            $result = self::number($left) <=> self::number($right);
        } else {
            // Excel 的字串比較不分大小寫。
            $result = strcmp(mb_strtolower(self::text($left)), mb_strtolower(self::text($right)));
            $result = $result <=> 0;
        }

        return match ($operator) {
            '=' => $result === 0,
            '<>', '!=' => $result !== 0,
            '<' => $result < 0,
            '>' => $result > 0,
            '<=' => $result <= 0,
            '>=' => $result >= 0,
            default => throw FormulaException::syntax("未知的比較運算子 {$operator}。"),
        };
    }

    /**
     * @param  list<mixed>  $values
     * @return list<mixed>
     */
    private static function flatten(array $values): array
    {
        $flat = [];

        array_walk_recursive($values, static function (mixed $value) use (&$flat): void {
            $flat[] = $value;
        });

        return $flat;
    }

    // ── 解析 ──────────────────────────────────────────────────────────────

    /** @return list<array{0: string, 1: mixed}> */
    private static function tokenize(string $source): array
    {
        $tokens = [];
        $length = strlen($source);
        $i = 0;

        while ($i < $length) {
            $char = $source[$i];

            if (ctype_space($char)) {
                $i++;

                continue;
            }

            if (ctype_digit($char) || ($char === '.' && $i + 1 < $length && ctype_digit($source[$i + 1]))) {
                preg_match('/\G\d*\.?\d+(?:[eE][+-]?\d+)?|\G\d+\.?/', $source, $match, 0, $i);
                $tokens[] = ['num', str_contains($match[0], '.') || stripos($match[0], 'e') !== false ? (float) $match[0] : (int) $match[0]];
                $i += strlen($match[0]);

                continue;
            }

            if ($char === '"') {
                $value = '';
                $i++;

                while (true) {
                    if ($i >= $length) {
                        throw FormulaException::syntax('字串缺少結尾的引號。');
                    }

                    if ($source[$i] === '"') {
                        if (($source[$i + 1] ?? '') === '"') {
                            $value .= '"';
                            $i += 2;

                            continue;
                        }

                        $i++;

                        break;
                    }

                    $value .= $source[$i++];
                }

                $tokens[] = ['str', $value];

                continue;
            }

            if ($char === '[') {
                $end = strpos($source, ']', $i);

                if ($end === false) {
                    throw FormulaException::syntax('參照缺少結尾的 ]。');
                }

                $name = trim(substr($source, $i + 1, $end - $i - 1));

                if ($name === '') {
                    throw FormulaException::syntax('[] 參照不可為空。');
                }

                $tokens[] = ['ref', $name];
                $i = $end + 1;

                continue;
            }

            if (preg_match('/\G[A-Za-z_][A-Za-z0-9_.]*/', $source, $match, 0, $i)) {
                $word = $match[0];
                $i += strlen($word);
                $upper = strtoupper($word);

                $tokens[] = match (true) {
                    $upper === 'TRUE' => ['bool', true],
                    $upper === 'FALSE' => ['bool', false],
                    ($source[$i] ?? '') === '(' || (preg_match('/\G\s*\(/', $source, $m, 0, $i) === 1) => ['fn', $upper],
                    default => ['ref', $word],
                };

                continue;
            }

            foreach (['<=', '>=', '<>', '!='] as $operator) {
                if (substr($source, $i, 2) === $operator) {
                    $tokens[] = ['op', $operator];
                    $i += 2;

                    continue 2;
                }
            }

            if (str_contains('+-*/^&=<>%(),', $char)) {
                $tokens[] = [str_contains('(),', $char) ? $char : 'op', $char];
                $i++;

                continue;
            }

            throw FormulaException::syntax("無法辨識的字元「{$char}」。");
        }

        $tokens[] = ['end', ''];

        return $tokens;
    }

    /** @return array{0: string, 1: mixed} */
    private function peek(): array
    {
        return $this->tokens[$this->position];
    }

    /** @return array{0: string, 1: mixed} */
    private function next(): array
    {
        return $this->tokens[$this->position++];
    }

    /** @param list<string> $operators */
    private function acceptOperator(array $operators): ?string
    {
        $token = $this->peek();

        if ($token[0] === 'op' && in_array($token[1], $operators, true)) {
            $this->position++;

            return $token[1];
        }

        return null;
    }

    /** @return array<int|string, mixed> */
    private function parseComparison(): array
    {
        $left = $this->parseConcat();

        while (($operator = $this->acceptOperator(['=', '<>', '!=', '<', '>', '<=', '>='])) !== null) {
            $left = ['bin', $operator, $left, $this->parseConcat()];
        }

        return $left;
    }

    /** @return array<int|string, mixed> */
    private function parseConcat(): array
    {
        $left = $this->parseAdditive();

        while ($this->acceptOperator(['&']) !== null) {
            $left = ['bin', '&', $left, $this->parseAdditive()];
        }

        return $left;
    }

    /** @return array<int|string, mixed> */
    private function parseAdditive(): array
    {
        $left = $this->parseMultiplicative();

        while (($operator = $this->acceptOperator(['+', '-'])) !== null) {
            $left = ['bin', $operator, $left, $this->parseMultiplicative()];
        }

        return $left;
    }

    /** @return array<int|string, mixed> */
    private function parseMultiplicative(): array
    {
        $left = $this->parsePower();

        while (($operator = $this->acceptOperator(['*', '/'])) !== null) {
            $left = ['bin', $operator, $left, $this->parsePower()];
        }

        return $left;
    }

    /** @return array<int|string, mixed> */
    private function parsePower(): array
    {
        $base = $this->parseUnary();

        if ($this->acceptOperator(['^']) !== null) {
            return ['bin', '^', $base, $this->parsePower()];
        }

        return $base;
    }

    /** @return array<int|string, mixed> */
    private function parseUnary(): array
    {
        if (($operator = $this->acceptOperator(['-', '+'])) !== null) {
            return ['unary', $operator, $this->parseUnary()];
        }

        return $this->parsePostfix();
    }

    /** @return array<int|string, mixed> */
    private function parsePostfix(): array
    {
        $node = $this->parsePrimary();

        while ($this->acceptOperator(['%']) !== null) {
            $node = ['pct', $node];
        }

        return $node;
    }

    /** @return array<int|string, mixed> */
    private function parsePrimary(): array
    {
        $token = $this->next();

        switch ($token[0]) {
            case 'num':
            case 'str':
            case 'bool':
            case 'ref':
                return [$token[0], $token[1]];
            case '(':
                $inner = $this->parseComparison();
                $this->expect(')');

                return $inner;
            case 'fn':
                if (! in_array($token[1], self::FUNCTIONS, true)) {
                    throw new FormulaException('#NAME?', "未知函式 {$token[1]}。可用：".implode('、', self::FUNCTIONS).'。');
                }

                $this->expect('(');
                $arguments = [];

                if ($this->peek()[0] !== ')') {
                    $arguments[] = $this->parseComparison();

                    while ($this->peek()[0] === ',') {
                        $this->position++;
                        $arguments[] = $this->parseComparison();
                    }
                }

                $this->expect(')');

                return ['call', $token[1], $arguments];
            default:
                throw FormulaException::syntax($token[0] === 'end' ? '公式意外結束。' : "非預期的「{$token[1]}」。");
        }
    }

    private function expect(string $type): void
    {
        if ($this->next()[0] !== $type) {
            throw FormulaException::syntax("缺少「{$type}」。");
        }
    }
}
