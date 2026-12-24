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
            $prices[$id] = new Price($product->lowest(), $product->was(), $product->isPriceFrom());
            foreach ($product->getVariants() as $variant) {
                $prices[Offer::join($id, $variant->getId())] = new Price($variant->current(), $variant->was());
            }
        }

        return $prices;
    }

    public function expression(QueryBuilder $products): string
    {
        return CatalogFilter::PRODUCT.'.lowest';
    }
}
