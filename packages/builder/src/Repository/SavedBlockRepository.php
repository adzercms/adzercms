<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Repository;

use AdzerCMS\Builder\Entity\SavedBlock;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<SavedBlock> */
class SavedBlockRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SavedBlock::class);
    }

    /** @return list<SavedBlock> */
    public function ordered(): array
    {
        return $this->findBy([], ['position' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<array{values: array<string, string>, style: array<string, array<string, array<string, string>>>}> */
    public function held(): array
    {
        return array_values($this->createQueryBuilder('b')->select('b.values', 'b.style')->getQuery()->getArrayResult());
    }
}
