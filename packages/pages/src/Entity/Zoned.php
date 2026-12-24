<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Entity;

use AdzerCMS\Core\Site\Hosts;
use Doctrine\ORM\Mapping as ORM;

trait Zoned
{
    #[ORM\Column(length: Hosts::ZONE, options: ['default' => ''])]
    private string $zone = '';

    public function getZone(): ?string
    {
        return '' === $this->zone ? null : $this->zone;
    }
}
