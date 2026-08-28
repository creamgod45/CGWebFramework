<?php

namespace App\Enums;

/**
 * 產品線。
 *
 * 用 enum 而不是另一張表：產品線是「部署時就決定」的東西，
 * 不是使用者資料。改動要走發版，這正是我們要的 —— 它會出現在
 * 權限判斷與統計分組裡，不該讓人在後台隨手新增。
 */
enum IssueProduct: string
{
    case Core = 'core';
    case Portal = 'portal';
    case Mobile = 'mobile';
    case Integration = 'integration';

    public function label(): string
    {
        return __('issue.product.'.$this->value);
    }

    /** @return array<string, string> value => label，給 <select> 用 */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(
            fn (self $case) => [$case->value => $case->label()]
        )->all();
    }
}
