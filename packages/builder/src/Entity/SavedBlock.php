<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Entity;

use AdzerCMS\Builder\Repository\SavedBlockRepository;
use AdzerCMS\Pages\Entity\BlockRecord;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SavedBlockRepository::class)]
#[ORM\Table(name: 'builder_saved_blocks')]
#[ORM\Index(name: 'idx_builder_saved_blocks_project', columns: ['project_id', 'position'])]
class SavedBlock extends BlockRecord
{
    public const NAME = 120;

    /**
     * @param array<string, string> $values
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?Project $project,
        #[ORM\Column(length: self::NAME)]
        private string $name,
        string $type,
        array $values = [],
    ) {
        parent::__construct($type, $values);
    }

    public function getProject(): ?Project
    {
        return $this->project;
    }

    public function getName(): string
    {
        return $this->name;
    }
}
