<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Listing;

use AdzerCMS\Shop\Entity\Product;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface ListingDetails
{
    /**
     * @param non-empty-list<Product> $products
     *
     * @return array<int, Details>
     */
    public function details(array $products): array;
}
