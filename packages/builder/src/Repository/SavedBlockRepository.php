<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Repository;

use AdzerCMS\Builder\Entity\Project;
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
    public function of(?Project $project): array
    {
        return $this->findBy(['project' => $project], ['position' => 'ASC', 'id' => 'ASC']);
    }

    public function owned(?Project $project, int $id): ?SavedBlock
    {
        return $this->findOneBy(['id' => $id, 'project' => $project]);
    }

    /** @return list<array{values: array<string, string>, style: array<string, array<string, array<string, string>>>}> */
    public function onSite(): array
    {
        return array_values($this->createQueryBuilder('b')->select('b.values', 'b.style')->where('b.project IS NULL')->getQuery()->getArrayResult());
    }

    /**
     * @param list<int> $projects
     *
     * @return array<int, list<array{values: array<string, string>, style: array<string, array<string, array<string, string>>>}>>
     */
    public function held(array $projects): array
    {
        $held = [];
        foreach ($this->createQueryBuilder('b')->select('IDENTITY(b.project) AS project', 'b.values', 'b.style')->where('b.project IN (:projects)')->setParameter('projects', $projects)->getQuery()->getArrayResult() as $row) {
            $held[(int) $row['project']][] = ['values' => $row['values'], 'style' => $row['style']];
        }

        return $held;
    }
}
