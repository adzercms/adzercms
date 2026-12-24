<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Place;

use AdzerCMS\Contracts\Ui\Tab;
use AdzerCMS\Contracts\Ui\Tabs;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Shop\Categories;
use AdzerCMS\Shop\Products;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\Translation\t;

final readonly class RemovedTab implements Tabs
{
    public const string KEY = 'removed';

    private const int WEIGHT = 900;

    public function __construct(private Products $products, private Categories $categories)
    {
    }

    public function page(): string
    {
        return Places::ADMIN_PRODUCTS;
    }

    public function tabs(?int $subject): array
    {
        $removed = $this->products->removed();

        return 0 === $removed ? [] : [new Tab(self::KEY, t('shop.tab.removed'), self::WEIGHT, $removed)];
    }

    public function tab(string $key, ?int $subject, Request $request, array $sticky): array
    {
        $table = Table::of($request, ProductTabs::PRODUCTS, [
            Column::plain('photo'),
            Column::of('name', t('shop.column.name'), 'p.name'),
            Column::of('category', t('shop.column.category'), 'c.name')->aside(),
            Column::of('price', t('shop.column.price'), 'p.lowest')->aside(),
            Column::of('removed', t('shop.column.removed'), 'p.removed'),
            Column::plain('actions'),
        ], 'removed', t('shop.product.empty'), ascending: false, filters: [
            Filter::search(),
            Filter::select(Products::CATEGORY, t('shop.filter.category'), $this->categories->titles()),
        ], sticky: $sticky);

        return ['template' => '@Shop/admin/_products.html.twig', 'context' => ['table' => $table, 'rows' => $this->products->listing($table, true)]];
    }
}
