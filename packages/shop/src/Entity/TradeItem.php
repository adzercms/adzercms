<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Entity;

use AdzerCMS\Shop\Gtin;
use Doctrine\ORM\Mapping as ORM;

// ACMS-SHOP-0317
trait TradeItem
{
    /** @var array<string, string> */
    private const array LABELS = [
        'name' => 'shop.column.name',
        'price' => 'shop.column.price',
        'barcode' => 'shop.field.barcode',
        'parcel.weight' => 'shop.journal.parcel.weight',
        'parcel.length' => 'shop.journal.parcel.length',
        'parcel.width' => 'shop.journal.parcel.width',
        'parcel.height' => 'shop.journal.parcel.height',
    ];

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
