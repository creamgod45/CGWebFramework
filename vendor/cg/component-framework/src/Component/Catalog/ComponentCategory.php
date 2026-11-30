<?php

namespace Cg\ComponentFramework\Component\Catalog;

use InvalidArgumentException;

enum ComponentCategory: string
{
    case Primitive = 'primitive';
    case Action = 'action';
    case Field = 'field';
    case Data = 'data';
    case Feedback = 'feedback';
    case Navigation = 'navigation';
    case Status = 'status';
    case Content = 'content';
    case Overlay = 'overlay';
    case Structure = 'structure';
    case Accessibility = 'accessibility';

    public static function resolve(self|string $category): self
    {
        if ($category instanceof self) {
            return $category;
        }

        return self::tryFrom($category)
            ?? throw new InvalidArgumentException("未知的 Component category [{$category}]。");
    }

    public function label(): string
    {
        return match ($this) {
            self::Primitive => '基礎呈現',
            self::Action => '動作',
            self::Field => '輸入欄位',
            self::Data => '資料組合',
            self::Feedback => '回饋',
            self::Navigation => '導覽',
            self::Status => '狀態與流程',
            self::Content => '內容與媒體',
            self::Overlay => '浮動介面',
            self::Structure => '頁面結構',
            self::Accessibility => '可及性',
        };
    }
}
