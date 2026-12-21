<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Balance\Advances;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Payments\Closings;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\ItemSubject;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderItem;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @phpstan-import-type Item from Payment */
final readonly class OrderReceipts
{
    public const SERIES = 'purchase';

    public function __construct(
        private EntityManagerInterface $em,
        private TranslatorInterface $translator,
        private ?Closings $closings = null,
        private ?Advances $advances = null,
    ) {
    }

    /** @return list<Item> */
    public function items(Order $order): array
    {
        $items = array_map(static fn (OrderItem $item): array => [
            'name' => null === $item->getVariant() ? $item->getName() : $item->getName().', '.$item->getVariant(),
            'quantity' => $item->getQuantity(),
            'price' => $item->getPrice(),
            'subject' => ItemSubject::Goods->value,
        ], $order->getItems());
        $delivery = $order->getDeliveryPrice();
        if (null !== $delivery) {
            $items[] = ['name' => $this->translator->trans('shop.cart.delivery'), 'quantity' => 1, 'price' => $delivery, 'subject' => ItemSubject::Service->value];
        }

        return $items;
    }

    public function handOver(Order $order): ?Refusal
    {
        if (null === $this->closings || !$order->isPaid()) {
            return null;
        }

        if (PaymentMethod::Balance === $order->getPayment()) {
            return null === $order->getPayer()
                ? null
                : $this->advances?->handOver($order->getPayer(), OrderEntry::Purchase, (int) $order->getId(), $this->items($order), $order->getPhone(), $order->getEmail());
        }

        $payment = null === $order->getPaymentId() ? null : $this->em->find(Payment::class, $order->getPaymentId());

        return true === $payment?->isAdvance()
            ? $this->closings->record($payment, self::SERIES, (string) $order->getId(), $this->items($order), $order->getPhone(), $order->getEmail())
            : null;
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
