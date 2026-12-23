<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Catalog;

use AdzerCMS\Shop\Entity\Category;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** @phpstan-import-type Value from CatalogFilter */
final readonly class CatalogFilters
{
    private const string ORDER = 'catalog_order';

    /** @param iterable<CatalogFilter> $filters */
    public function __construct(
        #[AutowireIterator(CatalogFilter::class)]
        private iterable $filters,
    ) {
    }

    /**
     * @param array<array-key, mixed> $query
     * @param array<int, ?Category>   $pages
     *
     * @return array<int, array<string, Value>>
     */
    public function accept(array $query, array $pages): array
    {
        $accepted = array_map(static fn (): array => [], $pages);
        foreach ($this->filters as $filter) {
            $value = $query[$filter->key()] ?? null;
            if ((\is_string($value) && '' !== $value) || (\is_array($value) && [] !== $value)) {
                foreach ($filter->accept($value, $pages) as $page => $fitting) {
                    $accepted[$page][$filter->key()] = $fitting;
                }
            }
        }

        return $accepted;
    }

    /** @param array<string, Value> $values */
    public function narrow(QueryBuilder $products, array $values): bool
    {
        $order = null;
        foreach ($this->filters as $filter) {
            if (isset($values[$filter->key()])) {
                $order = $filter->narrow($products, $values[$filter->key()]) ?? $order;
            }
        }
        if (null === $order) {
            return false;
        }

        $products->addSelect($order->expression.' AS HIDDEN '.self::ORDER)->addOrderBy(self::ORDER, $order->direction);
        foreach ($order->parameters as $name => $value) {
            $products->setParameter($name, $value);
        }

        return true;
    }

    /**
     * @param array<string, Value> $values
     *
     * @return array<string, CatalogPanel>
     */
    public function panels(?Category $category, array $values): array
    {
        $panels = [];
        foreach ($this->filters as $filter) {
            $panel = $filter->panel($category, $values[$filter->key()] ?? null);
            if (null !== $panel) {
                $panels[$filter->key()] = $panel;
            }
        }

        return $panels;
    }
}
