<?php

declare(strict_types=1);

namespace AdzerCMS\Mailing\Repository;

use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Mailing\Entity\Broadcast;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Broadcast> */
class BroadcastRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Broadcast::class);
    }

    /** @return list<int> */
    public function numbers(): array
    {
        return array_values(array_map(intval(...), $this->createQueryBuilder('b')
            ->select('b.id')
            ->orderBy('b.id', \SortDirection::Ascending)
            ->getQuery()
            ->getSingleColumnResult()));
    }

    /** @return list<Broadcast> */
    public function listing(Table $table): array
    {
        $builder = $this->createQueryBuilder('b');
        $table->search($builder, 'b.body')->apply($builder);

        return $table->paginate($builder->addOrderBy('b.id', \SortDirection::Ascending)->getQuery());
    }
}
