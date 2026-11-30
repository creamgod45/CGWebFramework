<?php

namespace Cg\ComponentFramework\Enums;

enum NotifyType: string
{
    case SUCCESS = 'success';
    case INFO = 'info';
    case WARNING = 'warning';
    case DANGER = 'danger';

    public static function coerce(string|self|null $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        return self::tryFrom((string) $value) ?? self::INFO;
    }

    /** heroicons 的 path，放在 enum 是為了 PHP / JS 兩邊圖示一致 */
    public function iconPath(): string
    {
        return match ($this) {
            self::SUCCESS => 'M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.9-10.6a.75.75 0 0 0-1.2-.9l-3.2 4.4-1.7-1.7a.75.75 0 1 0-1.1 1.1l2.3 2.3c.3.3.9.3 1.1-.1l3.8-5.1Z',
            self::WARNING => 'M8.5 3.3c.7-1.2 2.3-1.2 3 0l5.6 9.7c.7 1.2-.2 2.7-1.5 2.7H4.4c-1.3 0-2.2-1.5-1.5-2.7l5.6-9.7ZM10 7a.75.75 0 0 0-.75.75v3a.75.75 0 0 0 1.5 0v-3A.75.75 0 0 0 10 7Zm0 7a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z',
            self::DANGER => 'M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM8.7 7.6a.75.75 0 0 0-1.1 1.1L8.9 10l-1.3 1.3a.75.75 0 1 0 1.1 1.1l1.3-1.3 1.3 1.3a.75.75 0 1 0 1.1-1.1L11.1 10l1.3-1.3a.75.75 0 0 0-1.1-1.1L10 8.9 8.7 7.6Z',
            self::INFO => 'M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM9.25 9a.75.75 0 0 1 1.5 0v4a.75.75 0 0 1-1.5 0V9ZM10 6a1 1 0 1 0 0 2 1 1 0 0 0 0-2Z',
        };
    }
}
