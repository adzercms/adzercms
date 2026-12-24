<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Shop\Entity\Product;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

// ACMS-SHOP-0332
#[AutoconfigureTag]
interface StoredPriceList extends PriceList
{
    /** @param array<int|string, PriceTag> $tags */
    public function recount(array $tags, ?Product $product): int;
}
