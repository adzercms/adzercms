<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Entity;

use AdzerCMS\Shop\CommodityCode;
use Doctrine\ORM\Mapping as ORM;

// ACMS-SHOP-0353
trait Commodity
{
    #[ORM\Column(length: CommodityCode::LENGTH, nullable: true)]
    private ?string $commodityCode = null;

    public function getCommodityCode(): ?string
    {
        return $this->commodityCode;
    }

    public function classify(?string $code): void
    {
        $this->commodityCode = $code;
    }
}
