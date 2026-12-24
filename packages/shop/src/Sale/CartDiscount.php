<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Shop\CartLine;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface CartDiscount
{
    /**
     * @param non-empty-list<CartLine> $lines
     *
     * @return array<int|string, CartPrice>
     */
    public function prices(array $lines): array;
}
