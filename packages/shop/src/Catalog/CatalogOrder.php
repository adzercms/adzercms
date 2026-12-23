<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Catalog;

final readonly class CatalogOrder
{
    /** @param array<string, mixed> $parameters */
    public function __construct(
        public string $expression,
        public \SortDirection $direction = \SortDirection::Ascending,
        public array $parameters = [],
    ) {
    }
}
