<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Place;

use AdzerCMS\Shop\Entity\Order;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Attribute\AsTwigFunction;

final readonly class OrderParts
{
    /** @param iterable<OrderCards> $cards */
    public function __construct(
        #[AutowireIterator(OrderCards::class)]
        private iterable $cards,
    ) {
    }

    /**
     * @param list<Order> $orders
     *
     * @return array<int, list<array{template: string, context: array<string, mixed>}>>
     */
    #[AsTwigFunction('shop_order_parts')]
    public function cards(array $orders): array
    {
        return Parts::gathered($this->cards, $orders, static fn (OrderCards $owner, array $orders): array => $owner->parts($orders));
    }
}
