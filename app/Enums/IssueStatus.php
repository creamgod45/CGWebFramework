<?php

namespace App\Enums;

/**
 * 問題單狀態。
 *
 * 轉移規則寫在 canTransitionTo()，而且**只有伺服器讀得到** ——
 * 前端送什麼狀態都要先過這一關。這是「狀態機在伺服器」的實作點。
 */
enum IssueStatus: string
{
    case Open = 'open';           // 剛建立，還沒有人接
    case InProgress = 'progress'; // 有處理者
    case Pending = 'pending';     // 等客戶回覆
    case Resolved = 'resolved';   // 已處理，等關單
    case Closed = 'closed';       // 結案

    public function label(): string
    {
        return __('issue.status.'.$this->value);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(
            fn (self $case) => [$case->value => $case->label()]
        )->all();
    }

    /** 使用者能自己改成的狀態：只有補充資料（回到 Open）與確認關單 */
    public function allowedForReporter(): array
    {
        return match ($this) {
            self::Pending => [self::Open],
            self::Resolved => [self::Closed, self::Open],
            default => [],
        };
    }

    /** 處理者能改成的狀態 */
    public function allowedForHandler(): array
    {
        return match ($this) {
            self::Open => [self::InProgress, self::Pending, self::Resolved],
            self::InProgress => [self::Pending, self::Resolved],
            self::Pending => [self::InProgress, self::Resolved],
            self::Resolved => [self::Closed, self::InProgress],
            self::Closed => [self::Open],
        };
    }

    public function isTerminal(): bool
    {
        return $this === self::Closed;
    }
}
