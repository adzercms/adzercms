<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Entity;

use AdzerCMS\Builder\Repository\SavedBlockRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SavedBlockRepository::class)]
#[ORM\Table(name: 'builder_saved_blocks')]
class SavedBlock extends SavedRecord
{
}
