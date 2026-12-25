<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Shop\Entity\Order;

// ACMS-SHOP-0105
final readonly class OrderCancelled
{
    public function __construct(public Order $order, public bool $restocked = true)
    {
    }
}
