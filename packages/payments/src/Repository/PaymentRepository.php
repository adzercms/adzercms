<?php

declare(strict_types=1);

namespace AdzerCMS\Payments\Repository;

use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Payment> */
class PaymentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Payment::class);
    }

    public function findByNumber(string $number): ?Payment
    {
        return $this->findOneBy(['number' => $number]);
    }

    public function findByOperation(string $operationId): ?Payment
    {
        return $this->findOneBy(['operationId' => $operationId]);
    }

    /**
     * @param list<int> $ids
     *
     * @return list<Payment>
     */
    public function known(array $ids, bool $locked = false): array
    {
        if ([] === $ids) {
            return [];
        }

        $query = $this->createQueryBuilder('p')
            ->where('p.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('p.id', \SortDirection::Descending)
            ->getQuery();
        if ($locked) {
            $query->setLockMode(LockMode::PESSIMISTIC_WRITE)->setHint(Query::HINT_REFRESH, true);
        }

        return $query->getResult();
    }

    /** @param list<string> $operations */
    public function confirmedOf(array $operations): ?Payment
    {
        return [] === $operations ? null : $this->createQueryBuilder('p')
            ->where('p.operationId IN (:operations)')
            ->andWhere('p.status = :confirmed')
            ->setParameter('operations', $operations)
            ->setParameter('confirmed', PaymentStatus::Confirmed->value)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<Payment> */
    public function started(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.status = :pending')
            ->andWhere('p.expiresAt > :now')
            ->andWhere('p.operationId IS NOT NULL')
            ->setParameter('pending', PaymentStatus::Pending->value)
            ->setParameter('now', $now)
            ->orderBy('p.createdAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function ofMethod(string $method, PaymentStatus $status, string $term = ''): QueryBuilder
    {
        $builder = $this->createQueryBuilder('p')
            ->where('p.status = :status')
            ->andWhere('p.method = :method')
            ->setParameter('status', $status->value)
            ->setParameter('method', $method);

        return '' === $term ? $builder : $builder->andWhere(Filter::matching($builder, $term, ['p.payer', 'p.description']));
    }

    /**
     * @param list<string> $methods
     *
     * @return list<Payment>
     */
    public function awaiting(string $payer, array $methods, \DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.payer = :payer')
            ->andWhere('p.status = :pending')
            ->andWhere('p.method IN (:methods)')
            ->andWhere('p.expiresAt > :now')
            ->setParameter('payer', $payer)
            ->setParameter('pending', PaymentStatus::Pending->value)
            ->setParameter('methods', $methods)
            ->setParameter('now', $now)
            ->orderBy('p.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    public function countOfMethod(string $method, PaymentStatus $status): int
    {
        return (int) $this->ofMethod($method, $status)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();
    }

    /** @return list<Payment> */
    public function lockStale(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.status = :pending')
            ->andWhere('p.expiresAt <= :now')
            ->setParameter('pending', PaymentStatus::Pending->value)
            ->setParameter('now', $now)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }
}
