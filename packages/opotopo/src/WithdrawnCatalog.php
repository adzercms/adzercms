<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo;

use Opotopo\SellerApi\Catalog\CatalogSource;

final readonly class WithdrawnCatalog implements CatalogSource
{
    /** @return array{} */
    public function mapping(): array
    {
        return [];
    }

    /** @return array{} */
    public function records(): iterable
    {
        return [];
    }
}
