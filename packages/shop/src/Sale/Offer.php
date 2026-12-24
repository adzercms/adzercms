<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Shop\Entity\Parcel;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Entity\Variant;

final readonly class Offer
{
    private const GLUE = '.';

    public function __construct(
        public Product $product,
        public ?Variant $variant,
        public Terms $terms = new Terms(),
    ) {
    }

    public static function join(int $product, ?int $variant): string
    {
        return null === $variant ? (string) $product : $product.self::GLUE.$variant;
    }

    /** @return array{int, ?int} */
    public static function ids(string $key): array
    {
        $ids = explode(self::GLUE, $key, 2);

        return [(int) $ids[0], isset($ids[1]) ? (int) $ids[1] : null];
    }

    public function key(): string
    {
        return self::join((int) $this->product->getId(), $this->variant?->getId());
    }

    public function name(?int $limit = null): string
    {
        $variant = null === $this->variant ? '' : ', '.$this->variant->getName();

        return mb_substr($this->product->getName(), 0, null === $limit ? null : $limit - mb_strlen($variant)).$variant;
    }

    public function barcode(): ?string
    {
        return ($this->variant ?? $this->product)->getBarcode();
    }

    public function parcel(): ?Parcel
    {
        return $this->variant?->getParcel() ?? $this->product->getParcel();
    }

    public function price(): string
    {
        return $this->terms->price ?? $this->variant?->current() ?? $this->product->lowest();
    }

    public function was(): ?string
    {
        return null === $this->terms->price ? ($this->variant ?? $this->product)->was() : $this->terms->was;
    }

    public function at(string $price): self
    {
        return new self($this->product, $this->variant, $this->terms->at($price, $this->was() ?? $this->price()));
    }
}
