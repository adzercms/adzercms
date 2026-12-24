<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Catalog;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** @phpstan-import-type Value from CatalogFilter */
#[AutoconfigureTag]
interface DefaultOrder
{
    /** @param array<string, Value> $values */
    public function order(array $values): ?CatalogOrder;
}
