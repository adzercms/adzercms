<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Entity;

use AdzerCMS\Shop\Gtin;
use Doctrine\ORM\Mapping as ORM;

// ACMS-SHOP-0317
trait TradeItem
{
    #[ORM\Column(length: Gtin::LENGTH, nullable: true)]
    private ?string $barcode = null;

    #[ORM\Embedded(class: Parcel::class, columnPrefix: 'parcel_')]
    private ?Parcel $parcel = null;

    public function getBarcode(): ?string
    {
        return $this->barcode;
    }

    public function getParcel(): ?Parcel
    {
        return true === $this->parcel?->isKnown() ? $this->parcel : null;
    }

    public function pack(?string $barcode, ?Parcel $parcel): void
    {
        $this->barcode = $barcode;
        $this->parcel = $parcel;
    }
}
