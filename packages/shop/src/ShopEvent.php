<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Notice\Event;

enum ShopEvent: string implements Event
{
    case NewOrder = 'shop.event.new_order';
    case OrderTaken = 'shop.event.order_taken';
    case OrderPaid = 'shop.event.order_paid';
    case OrderCancelled = 'shop.event.order_cancelled';

    public function key(): string
    {
        return $this->value;
    }

    public function template(): string
    {
        return match ($this) {
            self::NewOrder => '@Shop/notice/new_order',
            self::OrderTaken => '@Shop/notice/order_taken',
            self::OrderPaid => '@Shop/notice/order_paid',
            self::OrderCancelled => '@Shop/notice/order_cancelled',
        };
    }

    public function awaited(): bool
    {
        return match ($this) {
            self::OrderTaken, self::OrderPaid => true,
            self::NewOrder, self::OrderCancelled => false,
        };
    }
}
