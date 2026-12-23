<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Catalog;

use Symfony\Contracts\Translation\TranslatableInterface;

/** @phpstan-import-type Value from CatalogFilter */
final readonly class CatalogCondition
{
    /** @param Value|null $rest */
    public function __construct(
        public TranslatableInterface $label,
        public string|array|null $rest = null,
    ) {
    }
}
