<?php

namespace App\Enums;

/** 問題種類。分類影響的是流程與統計，不影響權限 */
enum IssueCategory: string
{
    case Bug = 'bug';
    case Question = 'question';
    case Feature = 'feature';
    case Billing = 'billing';
    case Other = 'other';

    public function label(): string
    {
        return __('issue.category.'.$this->value);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(
            fn (self $case) => [$case->value => $case->label()]
        )->all();
    }
}
