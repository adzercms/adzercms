<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Catalog\CatalogFilter;
use Doctrine\ORM\QueryBuilder;

final readonly class OwnPrices implements PriceList
{
    public function currency(): string
    {
        return Money::CURRENCY;
    }

    public function prices(array $products): array
    {
        $prices = [];
        foreach ($products as $product) {
            $id = (int) $product->getId();
            $variants = [];
            foreach ($product->getVariants() as $variant) {
                $variants[] = $prices[Offer::join($id, $variant->getId())] = new Price($variant->current(), $variant->was());
            }
            $prices[$id] = [] === $variants ? Price::under($product->getPrice() ?? $product->lowest(), $product->lowest()) : Price::lowest($variants);
        }

        return $prices;
    }

    public function expression(QueryBuilder $products): string
    {
        return CatalogFilter::PRODUCT.'.lowest';
    }
}
