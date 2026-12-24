<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Place;

use AdzerCMS\Shop\Entity\Product;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface ProductActions
{
    /**
     * @param non-empty-list<Product> $products
     *
     * @return array<int, array{template: string, context: array<string, mixed>}>
     */
    public function actions(array $products): array;
}
