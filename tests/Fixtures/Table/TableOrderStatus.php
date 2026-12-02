<?php

namespace Tests\Fixtures\Table;

enum TableOrderStatus: string
{
    case Paid = 'paid';
    case Pending = 'pending';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Paid => '已付款',
            self::Pending => '待付款',
            self::Refunded => '已退款',
        };
    }
}
