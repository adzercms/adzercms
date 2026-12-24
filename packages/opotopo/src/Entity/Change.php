<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'opotopo_change')]
class Change
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64)]
    private string $catalog;

    #[ORM\Column(length: 190)]
    private string $itemKey;
}
