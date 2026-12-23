<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'invoice_series')]
class Series
{
    #[ORM\Id]
    #[ORM\Column(length: 8)]
    private string $prefix;

    #[ORM\Column]
    private int $ordinal;
}
