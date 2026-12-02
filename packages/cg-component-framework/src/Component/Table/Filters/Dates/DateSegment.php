<?php

namespace Cg\ComponentFramework\Component\Table\Filters\Dates;

use Carbon\CarbonImmutable;

/**
 * 一段時間：[from, until)，from 含、until 不含；任一端為 null 代表不設限。
 *
 * 使用者輸入的「到 2026-12-12」會存成 until = 2026-12-13 00:00，
 * 這樣不論日期或日期時間欄位都能用 >= 與 < 比對，不必處理 23:59:59.999。
 */
final class DateSegment
{
    public function __construct(
        public readonly ?CarbonImmutable $from,
        public readonly ?CarbonImmutable $until,
        public readonly string $label,
    ) {}

    public function contains(CarbonImmutable $moment): bool
    {
        return ($this->from === null || $moment->greaterThanOrEqualTo($this->from))
            && ($this->until === null || $moment->lessThan($this->until));
    }

    /** $other 是否整段落在這一段之內（用於檢查可選範圍）。 */
    public function covers(self $other): bool
    {
        $fromOk = $this->from === null || ($other->from !== null && $other->from->greaterThanOrEqualTo($this->from));
        $untilOk = $this->until === null || ($other->until !== null && $other->until->lessThanOrEqualTo($this->until));

        return $fromOk && $untilOk;
    }

    public function withBounds(?CarbonImmutable $from, ?CarbonImmutable $until): self
    {
        return new self($from, $until, $this->label);
    }
}
