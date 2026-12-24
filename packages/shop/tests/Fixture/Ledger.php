<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Fixture;

use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Sale\Discounts;
use AdzerCMS\Shop\Sale\PriceTag;
use AdzerCMS\Shop\Sale\StoredPriceList;
use Doctrine\ORM\QueryBuilder;

final class Ledger implements StoredPriceList
{
    public const string CURRENCY = 'EUR';
    private const string PRICE = '50';

    /** @var list<array{?int, array<int|string, string>, array<int|string, string>}> */
    public array $recounted = [];
    public int $changed = 0;

    public function __construct(private readonly Discounts $discounts)
    {
    }

    public function currency(): ?string
    {
        return null;
    }

    public function prices(array $products): array
    {
        return [];
    }

    public function expression(QueryBuilder $products): string
    {
        return '0';
    }

    public function recount(array $tags, ?Product $product): int
    {
        $this->recounted[] = [
            $product?->getId(),
            array_map(static fn (PriceTag $tag): string => $tag->price, $tags),
            $this->discounts->of(array_map(static fn (PriceTag $tag): PriceTag => $tag->at(self::PRICE, self::CURRENCY), $tags)),
        ];

        return $this->changed;
    }
}
