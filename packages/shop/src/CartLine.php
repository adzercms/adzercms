<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Sale\Offer;

final readonly class CartLine
{
    public function __construct(public Offer $offer, public int $quantity)
    {
    }

    public function sum(): string
    {
        return Money::multiply($this->offer->price(), $this->quantity);
    }
}
