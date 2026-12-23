<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Payments\Closings;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\ItemSubject;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderItem;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @phpstan-import-type Item from Payment */
final readonly class OrderReceipts
{
    public const SERIES = 'purchase';

    public function __construct(private TranslatorInterface $translator, private ?Closings $closings = null)
    {
    }

    /** @return list<Item> */
    public function items(Order $order): array
    {
        $items = array_map(static fn (OrderItem $item): array => [
            'name' => null === $item->getVariant() ? $item->getName() : $item->getName().', '.$item->getVariant(),
            'quantity' => $item->getQuantity(),
            'price' => $item->getPrice(),
            'subject' => ($item->getSubject() ?? ItemSubject::Goods)->value,
        ] + ($item->isDelivered() ? [] : ['settled' => true]), $order->getItems());
        $delivery = $order->getDeliveryPrice();
        if (null !== $delivery) {
            $items[] = ['name' => $this->translator->trans('shop.cart.delivery'), 'quantity' => 1, 'price' => $delivery, 'subject' => ItemSubject::Service->value];
        }

        return $items;
    }

    public function reopen(Order $order, bool $returned): void
    {
        $this->closings?->reopen(self::SERIES, (string) $order->getId(), $returned);
    }

    public function returned(Order $order): bool
    {
        return true === $this->closings?->returned(self::SERIES, (string) $order->getId());
    }
}
