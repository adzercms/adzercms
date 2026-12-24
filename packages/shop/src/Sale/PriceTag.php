<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Core\Ui\Money;

final readonly class PriceTag
{
    public function __construct(
        public int $product,
        public ?int $variant,
        public int $category,
        public string $price,
        public string $currency = Money::CURRENCY,
    ) {
    }

    public function key(): string
    {
        return Offer::join($this->product, $this->variant);
    }

    public function at(string $price, string $currency): self
    {
        return new self($this->product, $this->variant, $this->category, $price, $currency);
    }
}
