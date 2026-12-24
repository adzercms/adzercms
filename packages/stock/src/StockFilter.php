<?php

declare(strict_types=1);

namespace AdzerCMS\Stock;

use AdzerCMS\Shop\Catalog\CatalogCondition;
use AdzerCMS\Shop\Catalog\CatalogFilter;
use AdzerCMS\Shop\Catalog\CatalogOrder;
use AdzerCMS\Shop\Catalog\CatalogPanel;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Stock\Entity\Level;
use Doctrine\ORM\QueryBuilder;

use function Symfony\Component\Translation\t;

final readonly class StockFilter implements CatalogFilter
{
    private const string ON = '1';

    public function key(): string
    {
        return 'stock';
    }

    public function accept(string|array $value, array $pages): array
    {
        return self::ON === $value ? array_map(static fn (): string => self::ON, $pages) : [];
    }

    public function narrow(QueryBuilder $products, string|array $value): ?CatalogOrder
    {
        $level = Level::class;
        $products->andWhere(<<<DQL
            EXISTS (SELECT stock_left.id FROM $level stock_left WHERE stock_left.product = p AND stock_left.quantity > 0)
            OR NOT EXISTS (SELECT stock_any.id FROM $level stock_any WHERE stock_any.product = p)
            DQL);

        return null;
    }

    public function panel(?Category $category, string|array|null $value): CatalogPanel
    {
        return new CatalogPanel(
            '@Stock/_filter.html.twig',
            ['name' => $this->key(), 'on' => null !== $value],
            null === $value ? [] : [new CatalogCondition(t('stock.filter'))],
        );
    }
}
