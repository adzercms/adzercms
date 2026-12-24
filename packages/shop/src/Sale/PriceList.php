<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Shop\Entity\Product;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface PriceList
{
    public function currency(): ?string;

    /**
     * @param non-empty-list<Product> $products
     *
     * @return array<int|string, Price>
     */
    public function prices(array $products): array;

    public function expression(QueryBuilder $products): string;
}
