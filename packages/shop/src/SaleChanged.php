<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Shop\Entity\Order;

final readonly class SaleChanged
{
    public function __construct(public Order $order)
    {
    }
}
