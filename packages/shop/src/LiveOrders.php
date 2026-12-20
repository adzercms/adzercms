<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Realtime\LiveEntities;
use AdzerCMS\Shop\Entity\Order;

final readonly class LiveOrders implements LiveEntities
{
    public function fields(): array
    {
        return [Order::class => ['status']];
    }

    public function owner(object $entity): ?User
    {
        return null;
    }

    public function staff(): bool
    {
        return true;
    }
}
