<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Payments\OwnerPayments;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderPayment;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Attribute\AsTwigFunction;

use function Symfony\Component\Translation\t;

final readonly class Unpaid
{
    public function __construct(private EntityManagerInterface $em, private ?OwnerPayments $payments = null)
    {
    }

    /**
     * @param list<Order> $orders
     *
     * @return array<int, TranslatableInterface>
     */
    #[AsTwigFunction('order_unpaid')]
    public function reasons(array $orders): array
    {
        $unpaid = array_filter($orders, static fn (Order $order): bool => $order->isLapsed() || OrderStatus::AwaitingPayment === $order->getStatus());
        $latest = $this->latest($unpaid);
        $rejected = $this->payments?->rejected(array_values($latest)) ?? [];

        $reasons = [];
        foreach ($unpaid as $order) {
            $id = (int) $order->getId();
            if (\in_array($latest[$id] ?? null, $rejected, true)) {
                $reasons[$id] = t('shop.unpaid.rejected');
            } elseif ($order->isLapsed()) {
                $reasons[$id] = t('shop.unpaid.lapsed');
            }
        }

        return $reasons;
    }

    /**
     * @param array<int, Order> $orders
     *
     * @return array<int, int>
     */
    private function latest(array $orders): array
    {
        if ([] === $orders || null === $this->payments) {
            return [];
        }

        /** @var list<array{order_id: int|string, payment: int|string}> $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('IDENTITY(p.order) AS order_id', 'MAX(p.paymentId) AS payment')
            ->from(OrderPayment::class, 'p')
            ->where('p.order IN (:orders)')
            ->setParameter('orders', array_values($orders))
            ->groupBy('p.order')
            ->getQuery()->getArrayResult();

        $latest = [];
        foreach ($rows as $row) {
            $latest[(int) $row['order_id']] = (int) $row['payment'];
        }

        return $latest;
    }
}
