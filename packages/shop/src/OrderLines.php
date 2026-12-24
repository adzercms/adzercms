<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderItem;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @phpstan-type Line array{name: string, quantity: int, price: string} */
final readonly class OrderLines
{
    public function __construct(private TranslatorInterface $translator, private Language $language)
    {
    }

    /** @return list<Line> */
    public function of(Order $order): array
    {
        return $this->language->within(null, function () use ($order): array {
            $lines = array_map(static fn (OrderItem $item): array => ['name' => $item->title(), 'quantity' => $item->getQuantity(), 'price' => $item->getPrice()], $order->getItems());
            $delivery = $order->getDeliveryPrice();

            return null === $delivery ? $lines : [...$lines, ['name' => $this->translator->trans('shop.cart.delivery'), 'quantity' => 1, 'price' => $delivery]];
        });
    }
}
