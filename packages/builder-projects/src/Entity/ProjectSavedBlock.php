<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects\Entity;

use AdzerCMS\Builder\Entity\SavedRecord;
use AdzerCMS\BuilderProjects\Repository\ProjectSavedBlockRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProjectSavedBlockRepository::class)]
#[ORM\Table(name: 'builder_project_saved_blocks')]
#[ORM\Index(name: 'idx_builder_project_saved_blocks_project', columns: ['project_id', 'position'])]
class ProjectSavedBlock extends SavedRecord
{
    /**
     * @param array<string, string> $values
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Project $project,
        string $name,
        string $type,
        array $values = [],
    ) {
        parent::__construct($name, $type, $values);
    }

    public function getProject(): Project
    {
        return $this->project;
    }
}
