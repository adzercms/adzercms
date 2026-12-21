<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Repository;

use AdzerCMS\Balance\Entity\LedgerEntry;
use AdzerCMS\Balance\EntryKind;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Payments\Entity\Closing;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<LedgerEntry> */
class LedgerEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LedgerEntry::class);
    }

    public function reread(LedgerEntry $entry): ?LedgerEntry
    {
        return $this->createQueryBuilder('e')
            ->where('e.id = :id')
            ->setParameter('id', $entry->getId())
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }

    public function lastPayment(User $user, ?LedgerEntry $except = null): ?\DateTimeImmutable
    {
        $builder = $this->createQueryBuilder('e')
            ->select('MAX(e.occurredAt)')
            ->where('e.user = :user')
            ->andWhere('e.kind = :kind')
            ->setParameter('user', $user)
            ->setParameter('kind', EntryKind::Payment->key());

        if (null !== $except) {
            $builder->andWhere('e.id <> :except')->setParameter('except', $except->getId());
        }

        return self::moment($builder->getQuery()->getSingleScalarResult());
    }

    /** @return list<LedgerEntry> */
    public function advances(string $series, string $number, \DateTimeImmutable $until): array
    {
        return $this->createQueryBuilder('e')
            ->addSelect('p', 'u')
            ->join('e.payment', 'p')
            ->join('e.user', 'u')
            ->where('p.advance = true')
            ->andWhere('e.occurredAt < :until')
            ->andWhere('e.amount > (SELECT COALESCE(SUM(c.amount), 0) FROM '.Closing::class.' c WHERE c.payment = p AND c.returnedAt IS NULL)')
            ->andWhere('NOT EXISTS (SELECT n.id FROM '.Closing::class.' n WHERE n.payment = p AND n.series = :series AND n.number = :number)')
            ->setParameter('until', $until)
            ->setParameter('series', $series)
            ->setParameter('number', $number)
            ->orderBy('e.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function firstYear(\DateTimeImmutable $fallback, ?User $user = null): int
    {
        $builder = $this->createQueryBuilder('e')->select('MIN(e.occurredAt)');

        if (null !== $user) {
            $builder->where('e.user = :user')->setParameter('user', $user);
        }

        return (int) (self::moment($builder->getQuery()->getSingleScalarResult()) ?? $fallback)->format('Y');
    }

    private static function moment(mixed $value): ?\DateTimeImmutable
    {
        return \is_string($value) ? new \DateTimeImmutable($value) : null;
    }
}
