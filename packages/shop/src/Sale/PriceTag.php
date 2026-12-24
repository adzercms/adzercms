<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

final readonly class PriceTag
{
    public function __construct(public int $product, public ?int $variant, public int $category, public string $price)
    {
    }

    public function key(): string
    {
        return Offer::join($this->product, $this->variant);
    }
}
