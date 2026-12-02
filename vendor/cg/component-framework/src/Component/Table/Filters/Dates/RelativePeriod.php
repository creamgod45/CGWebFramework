<?php

namespace Cg\ComponentFramework\Component\Table\Filters\Dates;

use Carbon\CarbonImmutable;

/**
 * 相對時間週期語法：以「現在」為一端的時間區間。
 *
 *   -3d   過去 3 天～現在         +5h   現在～未來 5 小時
 *   3d    沒有正負號視同「-」     1M2w  可以串接多個單位（過去 1 個月又 2 週）
 *
 * 單位大小寫有別：s 秒、m 分、M 月、S 季；時 H／h、天 D／d、週 W／w、年 Y／y 不分大小寫。
 * 全形字（Ｍ、３ｄ）會先轉成半形。
 */
final class RelativePeriod
{
    /** 單位 => [Carbon 單位, 每單位倍數, 顯示名稱] */
    private const UNITS = [
        's' => ['second', 1, '秒'],
        'm' => ['minute', 1, '分鐘'],
        'h' => ['hour', 1, '小時'],
        'H' => ['hour', 1, '小時'],
        'd' => ['day', 1, '天'],
        'D' => ['day', 1, '天'],
        'w' => ['week', 1, '週'],
        'W' => ['week', 1, '週'],
        'M' => ['month', 1, '個月'],
        'S' => ['month', 3, '季'],
        'y' => ['year', 1, '年'],
        'Y' => ['year', 1, '年'],
    ];

    private const MAX_LENGTH = 64;

    /** @param  list<array{int, string}>  $parts  [數量, 單位字元] */
    private function __construct(
        public readonly bool $future,
        public readonly array $parts,
        public readonly string $source,
    ) {}

    /** 不是週期語法時回傳 null（例如日期字串），交給呼叫端改用其他解析方式。 */
    public static function parse(string $value): ?self
    {
        $normalized = trim(self::halfWidth($value));

        if ($normalized === '' || strlen($normalized) > self::MAX_LENGTH) {
            return null;
        }

        if (! preg_match('/^([+-])?\s*((?:\d{1,6}\s*[smhHdDwWMSyY]\s*)+)$/', $normalized, $match)) {
            return null;
        }

        preg_match_all('/(\d{1,6})\s*([smhHdDwWMSyY])/', $match[2], $tokens, PREG_SET_ORDER);
        $parts = [];

        foreach ($tokens as $token) {
            $amount = (int) $token[1];

            if ($amount === 0) {
                return null;
            }

            $parts[] = [$amount, $token[2]];
        }

        return new self($match[1] === '+', $parts, $normalized);
    }

    public static function isPeriod(string $value): bool
    {
        return self::parse($value) !== null;
    }

    /** @return array{CarbonImmutable, CarbonImmutable} 由早到晚的兩個時間點，其中一端是 $now */
    public function bounds(CarbonImmutable $now): array
    {
        $other = $now;

        foreach ($this->parts as [$amount, $unit]) {
            [$carbonUnit, $multiplier] = self::UNITS[$unit];
            $count = $amount * $multiplier;

            // 月、年用 NoOverflow：3/31 往前 1 個月是 2/28（或 29），不會跳到 3/3。
            $other = match ($carbonUnit) {
                'month' => $this->future ? $other->addMonthsNoOverflow($count) : $other->subMonthsNoOverflow($count),
                'year' => $this->future ? $other->addYearsNoOverflow($count) : $other->subYearsNoOverflow($count),
                default => $this->future ? $other->add($carbonUnit, $count) : $other->sub($carbonUnit, $count),
            };
        }

        return $this->future ? [$now, $other] : [$other, $now];
    }

    /** 例如「過去 3 天」、「未來 1 個月 2 週」。 */
    public function describe(): string
    {
        $parts = array_map(static fn (array $part): string => $part[0].' '.self::UNITS[$part[1]][2], $this->parts);

        return ($this->future ? '未來 ' : '過去 ').implode(' ', $parts);
    }

    public static function halfWidth(string $value): string
    {
        return function_exists('mb_convert_kana') ? mb_convert_kana($value, 'as', 'UTF-8') : $value;
    }
}
