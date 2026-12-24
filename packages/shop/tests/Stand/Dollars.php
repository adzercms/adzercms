<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Stand;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Catalog\CatalogFilter;
use AdzerCMS\Shop\Entity\Variant;
use AdzerCMS\Shop\Sale\CurrencyRates;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Shop\Sale\Price;
use AdzerCMS\Shop\Sale\PriceList;
use Doctrine\ORM\QueryBuilder;

final class Dollars implements PriceList, CurrencyRates
{
    public const string CURRENCY = 'USD';
    private const int RATE = 10;
    private const string VARIANT = 'dollars';

    public bool $open = false;
    public bool $quoted = true;

    public function currency(): ?string
    {
        return $this->open ? self::CURRENCY : null;
    }

    public function rate(string $currency): ?string
    {
        return $this->open && $this->quoted && self::CURRENCY === $currency ? (string) self::RATE : null;
    }

    public function prices(array $products): array
    {
        $prices = [];
        foreach ($products as $product) {
            foreach ($product->getVariants() as $variant) {
                $price = new Price(Money::divide($variant->getPrice(), self::RATE));
                $prices[(int) $product->getId()] ??= $price;
                $prices[Offer::join((int) $product->getId(), $variant->getId())] = $price;
            }
        }

        return $prices;
    }

    public function expression(QueryBuilder $products): string
    {
        $products->leftJoin(Variant::class, self::VARIANT, 'WITH', \sprintf('%1$s.product = %2$s AND %1$s.position = 1', self::VARIANT, CatalogFilter::PRODUCT));

        return self::VARIANT.'.price / '.self::RATE;
    }
}
