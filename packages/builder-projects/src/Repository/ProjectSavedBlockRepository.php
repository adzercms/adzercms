<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects\Repository;

use AdzerCMS\BuilderProjects\Entity\Project;
use AdzerCMS\BuilderProjects\Entity\ProjectSavedBlock;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ProjectSavedBlock> */
class ProjectSavedBlockRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProjectSavedBlock::class);
    }

    /** @return list<ProjectSavedBlock> */
    public function of(Project $project): array
    {
        return $this->findBy(['project' => $project], ['position' => 'ASC', 'id' => 'ASC']);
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
