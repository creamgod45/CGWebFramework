<?php

namespace Cg\ComponentFramework\Component\Table\Filters;

use Carbon\CarbonImmutable;

/**
 * 日期時間篩選器：精確到分鐘（withSeconds() 改為秒），使用 datetime-local 輸入框。
 *
 * DateTimeFilter::make('paid_at', '付款時間')
 *     ->range('-7d')                       // 只能選過去 7 天～現在
 *     ->presets(['-1h' => '最近 1 小時', '-1d' => '最近 24 小時'])
 *
 * 只寫日期（2026-11-12）時代表整天：作為起點是 00:00，作為終點則包含當天到 23:59:59。
 * 其他用法、可接受的值與驗證規則都與 DateFilter 相同。
 */
class DateTimeFilter extends DateFilter
{
    protected bool $withSeconds = false;

    protected string $customLabel = '自訂時間';

    public function withSeconds(bool $condition = true): static
    {
        $this->withSeconds = $condition;

        return $this;
    }

    protected function grain(): string
    {
        return $this->withSeconds ? 'second' : 'minute';
    }

    protected function inputType(): string
    {
        return 'datetime-local';
    }

    protected function inputFormat(): string
    {
        return $this->withSeconds ? 'Y-m-d\TH:i:s' : 'Y-m-d\TH:i';
    }

    protected function noun(): string
    {
        return '時間';
    }

    protected function queryValue(CarbonImmutable $moment): string
    {
        return $moment->format('Y-m-d H:i:s');
    }
}
