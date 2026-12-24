<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Shop\Entity\Order;

final readonly class ItemsReturned
{
    /** @param non-empty-array<int, int> $quantities */
    public function __construct(public Order $order, public array $quantities)
    {
    }
}
