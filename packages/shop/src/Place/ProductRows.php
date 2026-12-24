<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Place;

use AdzerCMS\Shop\Entity\Product;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\Translation\TranslatableInterface;

#[AutoconfigureTag]
interface ProductRows
{
    /**
     * @param non-empty-list<Product> $products
     *
     * @return array<int, TranslatableInterface>
     */
    public function notes(array $products): array;
}
