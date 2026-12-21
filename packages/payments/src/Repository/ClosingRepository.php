<?php

declare(strict_types=1);

namespace AdzerCMS\Payments\Repository;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Entity\Closing;
use AdzerCMS\Payments\Entity\Payment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Closing> */
class ClosingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Closing::class);
    }

    /**
     * @param list<Payment> $payments
     *
     * @return array<int, array<string, string>>
     */
    public function closed(array $payments): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.payment) AS payment', 'c.series AS series', 'SUM(c.amount) AS amount')
            ->where('c.payment IN (:payments)')
            ->andWhere('c.returnedAt IS NULL')
            ->setParameter('payments', $payments)
            ->groupBy('c.payment', 'c.series')
            ->getQuery()
            ->getArrayResult();

        $closed = [];
        foreach ($rows as $row) {
            $closed[(int) $row['payment']][(string) $row['series']] = Money::normalize((string) $row['amount']);
        }

        return $closed;
    }

    /** @return list<Closing> */
    public function unsent(): array
    {
        return $this->createQueryBuilder('c')
            ->addSelect('p')
            ->join('c.payment', 'p')
            ->where('c.sentAt IS NULL')
            ->orderBy('c.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function reread(Closing $closing): ?Closing
    {
        return $this->createQueryBuilder('c')
            ->where('c.id = :id')
            ->setParameter('id', $closing->getId())
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }

    /** @return list<Closing> */
    public function numbered(string $series, string $number): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.series = :series')
            ->andWhere('c.number = :number')
            ->setParameter('series', $series)
            ->setParameter('number', $number)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }
}
