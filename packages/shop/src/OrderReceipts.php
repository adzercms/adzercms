<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Closings;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\ItemSubject;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderItem;
use AdzerCMS\Shop\Sale\Exchange;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @phpstan-import-type Item from Payment */
final readonly class OrderReceipts
{
    public const SERIES = 'purchase';

    public function __construct(
        private TranslatorInterface $translator,
        private Language $language,
        private Exchange $exchange,
        private ?Closings $closings = null,
    ) {
    }

    /** @return list<Item> */
    public function items(Order $order): array
    {
        return $this->language->within(null, function () use ($order): array {
            $items = array_map(static fn (OrderItem $item): array => [
                'name' => $item->title(),
                'quantity' => $item->getQuantity(),
                'price' => $item->getPrice(),
                'subject' => ($item->getSubject() ?? ItemSubject::Goods)->value,
            ] + ($item->isDelivered() ? [] : ['settled' => true]), $order->getItems());
            $delivery = $order->getDeliveryPrice();
            if (null !== $delivery) {
                $items[] = ['name' => $this->translator->trans('shop.cart.delivery'), 'quantity' => 1, 'price' => $delivery, 'subject' => ItemSubject::Service->value];
            }

            return $items;
        });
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
        $items = $this->items($order);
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
