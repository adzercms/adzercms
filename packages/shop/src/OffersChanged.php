<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

// ACMS-SHOP-0311
final readonly class OffersChanged
{
    /** @param non-empty-list<string> $keys */
    public function __construct(public array $keys)
    {
    }
}
