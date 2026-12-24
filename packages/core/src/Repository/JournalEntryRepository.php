<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Repository;

use AdzerCMS\Core\Entity\JournalEntry;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Period;
use AdzerCMS\Core\Ui\Table;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<JournalEntry> */
final class JournalEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, JournalEntry::class);
    }

    /** @return list<JournalEntry> */
    public function page(Table $table, Period $period): array
    {
        $builder = $period->narrow($this->createQueryBuilder('e')->leftJoin('e.user', 'u')->addSelect('u'), 'e.createdAt');
        if ('' !== $table->term()) {
            $builder->andWhere(Filter::matching($builder, $table->term(), ['e.record', 'e.was', 'e.became', 'e.actor']));
        }
        $table->apply($builder);

        return $table->paginate($builder->addOrderBy('e.id', \SortDirection::Descending)->getQuery());
    }

    public function firstYear(\DateTimeImmutable $fallback): int
    {
        $first = $this->createQueryBuilder('e')->select('MIN(e.createdAt)')->getQuery()->getSingleScalarResult();

        return (int) (\is_string($first) ? new \DateTimeImmutable($first) : $fallback)->format('Y');
    }

    public function sweep(\DateTimeImmutable $before): int
    {
        return $this->createQueryBuilder('e')
            ->delete()
            ->where('e.createdAt < :before')
            ->setParameter('before', $before, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();
    }
}
