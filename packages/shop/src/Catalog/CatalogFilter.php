<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Catalog;

use AdzerCMS\Shop\Entity\Category;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** @phpstan-type Value string|array<array-key, mixed> */
#[AutoconfigureTag]
interface CatalogFilter
{
    public const string PRODUCT = 'p';
    public const string CATEGORY = 'c';

    public function key(): string;

    /**
     * @param Value                 $value
     * @param array<int, ?Category> $pages
     *
     * @return array<int, Value>
     */
    public function accept(string|array $value, array $pages): array;

    /** @param Value $value */
    public function narrow(QueryBuilder $products, string|array $value): ?CatalogOrder;

    /** @param Value|null $value */
    public function panel(?Category $category, string|array|null $value): ?CatalogPanel;
}
