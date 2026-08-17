<?php

namespace App\Enums;

/**
 * callout 的快速動作語意型別。
 * 自訂動作用 CUSTOM，label 由呼叫端給。
 */
enum NotifyAction: string
{
    case CONFIRM = 'confirm';
    case CANCEL = 'cancel';
    case ROLLBACK = 'rollback';
    case ABORT = 'abort';
    case DISMISS = 'dismiss';
    case CUSTOM = 'custom';

    public static function coerce(string|self|null $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        return self::tryFrom((string) $value) ?? self::CUSTOM;
    }

    public function label(): string
    {
        return __('view.notify.actions.'.$this->value);
    }

    public function style(): string
    {
        return match ($this) {
            self::CONFIRM => 'primary',
            self::ABORT, self::ROLLBACK => 'danger',
            default => 'ghost',
        };
    }

    /** 需要二次確認的破壞性動作 */
    public function isDestructive(): bool
    {
        return in_array($this, [self::ABORT, self::ROLLBACK], true);
    }
}
