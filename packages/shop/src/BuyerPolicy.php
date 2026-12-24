<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\AccountPolicy;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Shop\Controller\CheckoutController;
use AdzerCMS\Shop\Entity\Order;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\Translation\t;

final readonly class BuyerPolicy implements AccountPolicy
{
    public function __construct(private ShopSettings $settings, private EntityManagerInterface $em)
    {
    }

    public function registration(): bool
    {
        return $this->settings->registered();
    }

    public function registered(User $user): void
    {
    }

    public function deletion(): bool
    {
        return $this->settings->registered();
    }

    public function deletionRefusal(User $user): ?Refusal
    {
        $order = $this->em->createQueryBuilder()
            ->select('o')
            ->from(Order::class, 'o')
            ->where('o.buyer = :buyer', 'o.status = :awaiting', 'o.fromBalance > 0')
            ->setParameter('buyer', $user)
            ->setParameter('awaiting', OrderStatus::AwaitingPayment->value)
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();

        return $order instanceof Order ? new Refusal(t('shop.refusal.unpaid_part', ['number' => $order->getId()]), CheckoutController::ORDER, ['key' => $order->getKey()]) : null;
    }

    public function removalRefusal(User $user): ?Refusal
    {
        return null;
    }

    public function archived(User $user): void
    {
    }

    public function changed(User $user): void
    {
    }

    public function removing(User $user): void
    {
    }
}
