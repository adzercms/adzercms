<?php

declare(strict_types=1);

namespace AdzerCMS\Extensions\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'extension_placement')]
class ExtensionPlacement
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $advertisement;

    public function __construct(string $advertisement)
    {
        $this->advertisement = $advertisement;
    }

    public function getAdvertisement(): string
    {
        return $this->advertisement;
    }
}
