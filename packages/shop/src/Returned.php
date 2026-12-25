<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

// ACMS-SHOP-0309
final readonly class Returned
{
    public function __construct(public int $refunded, public int $restocked)
    {
    }

    public function within(int $quantity): self
    {
        return new self(min($quantity, $this->refunded), min($quantity, $this->restocked));
    }

    public function without(self $part): self
    {
        return new self($this->refunded - $part->refunded, $this->restocked - $part->restocked);
    }
}
