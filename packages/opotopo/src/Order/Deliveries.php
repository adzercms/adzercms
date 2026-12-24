<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Order;

use AdzerCMS\Opotopo\Entity\Delivery;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Opotopo\SellerApi\Webhooks\DeliveryStore;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;

use function Symfony\Component\Clock\now;

// ACMS-OTO-0015
final class Deliveries implements DeliveryStore
{
    private const LOCK = 'adzercms.opotopo.deliveries';

    private ?LockInterface $lock = null;

    public function __construct(private readonly EntityManagerInterface $em, private readonly LockFactory $locks)
    {
    }

    public function acquire(string $webhookId): bool
    {
        $lock = $this->locks->createLock(self::LOCK);
        $lock->acquire(true);
        $this->lock = $lock;

        return true;
    }

    public function release(string $webhookId): void
    {
        $this->lock?->release();
        $this->lock = null;
    }

    /**
     * @template T
     *
     * @param \Closure(): T $step
     *
     * @return T
     */
    public function alone(\Closure $step): mixed
    {
        $this->acquire('');
        try {
            return $step();
        } finally {
            $this->release('');
        }
    }

    public function processed(string $webhookId): bool
    {
        return [] !== $this->em->createQuery(\sprintf('SELECT d.webhookId FROM %s d WHERE d.webhookId = :id', Delivery::class))
            ->setParameter('id', $webhookId)
            ->getSingleColumnResult();
    }

    public function markProcessed(string $webhookId): void
    {
        $delivery = new Delivery($webhookId, now());
        $this->em->persist($delivery);
        $this->em->flush();
        $this->em->detach($delivery);
    }

    public function forget(\DateTimeImmutable $before): void
    {
        $this->em->createQuery(\sprintf('DELETE FROM %s d WHERE d.processedAt < :before', Delivery::class))
            ->setParameter('before', $before, Types::DATETIME_IMMUTABLE)
            ->execute();
    }
}
