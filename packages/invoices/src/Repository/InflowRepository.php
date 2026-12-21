<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Repository;

use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Invoices\Entity\Inflow;
use AdzerCMS\Invoices\InflowState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Inflow> */
class InflowRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Inflow::class);
    }

    /**
     * @param list<string> $uids
     *
     * @return list<string>
     */
    public function known(array $uids): array
    {
        if ([] === $uids) {
            return [];
        }

        return array_column($this->createQueryBuilder('f')
            ->select('f.uid')
            ->where('f.uid IN (:uids)')
            ->setParameter('uids', $uids)
            ->getQuery()
            ->getArrayResult(), 'uid');
    }

    /** @return list<Inflow> */
    public function waiting(): array
    {
        return $this->createQueryBuilder('f')
            ->where('f.state = :state')
            ->setParameter('state', InflowState::Waiting)
            ->orderBy('f.day', \SortDirection::Ascending)
            ->addOrderBy('f.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function searchQuery(string $term): QueryBuilder
    {
        $builder = $this->createQueryBuilder('f')
            ->leftJoin('f.invoice', 'i')
            ->addSelect('i');

        if ('' !== trim($term)) {
            $builder->andWhere(Filter::matching($builder, $term, ['f.payerName', 'f.payerInn', 'f.purpose', 'i.number']));
        }

        return $builder;
    }
}
