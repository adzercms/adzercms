<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Closings;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\ItemSubject;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderItem;
use AdzerCMS\Shop\Sale\Exchange;

/** @phpstan-import-type Item from Payment */
final readonly class OrderReceipts
{
    public const SERIES = 'purchase';

    public function __construct(
        private OrderLines $lines,
        private Exchange $exchange,
        private ?Closings $closings = null,
    ) {
    }

    /**
     * @param list<Item> $items
     *
     * @return list<Item>|null
     */
    public function rubles(array $items, string $currency): ?array
    {
        $rubles = [];
        foreach ($items as $item) {
            $price = $this->exchange->rubles($currency, $item['price']);
            if (null === $price) {
                return null;
            }
            $rubles[] = [...$item, 'price' => $price];
        }

        return $rubles;
    }

    /** @return list<Item> */
    public function due(Order $order): array
    {
        return $this->parts($order)[0];
    }

    /** @return list<Item> */
    public function covered(Order $order): array
    {
        return $this->parts($order)[1];
    }

    public function reopen(Order $order, bool $returned): void
    {
        $this->closings?->reopen(self::SERIES, (string) $order->getId(), $returned, $order->getPaymentIds());
    }

    /** @return array{list<Item>, list<Item>} */
    private function parts(Order $order): array
    {
        $items = array_map(static fn (array $line, ?OrderItem $item): array => $line
            + ['subject' => (null === $item ? ItemSubject::Service : $item->getSubject() ?? ItemSubject::Goods)->value]
            + (false === $item?->isDelivered() ? ['settled' => true] : []), $this->lines->of($order), $order->getItems());
        if (!$order->isSplit()) {
            return Money::isPositive($order->getFromBalance()) ? [[], $items] : [$items, []];
        }
        $due = PaymentService::cut($items, $order->getDue());

        return [$due, $items];
    }

    public function returned(Order $order): bool
    {
        return true === $this->closings?->returned(self::SERIES, (string) $order->getId());
    }
}
