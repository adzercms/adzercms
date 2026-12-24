<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/** @phpstan-require-extends ServiceEntityRepository */
trait Idempotent
{
    /**
     * @param list<string> $keys
     *
     * @return list<string>
     */
    public function known(array $keys): array
    {
        return [] === $keys ? [] : array_column($this->createQueryBuilder('n')
            ->select('n.idempotency')
            ->where('n.idempotency IN (:keys)')
            ->setParameter('keys', $keys)
            ->getQuery()
            ->getScalarResult(), 'idempotency');
    }
}
