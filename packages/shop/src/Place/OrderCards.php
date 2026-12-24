<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Place;

use AdzerCMS\Shop\Entity\Order;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface OrderCards
{
    /**
     * @param non-empty-list<Order> $orders
     *
     * @return array<int, array{template: string, context: array<string, mixed>}>
     */
    public function parts(array $orders): array;
}
