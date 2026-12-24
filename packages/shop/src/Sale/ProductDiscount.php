<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface ProductDiscount
{
    /**
     * @param non-empty-list<PriceTag> $tags
     *
     * @return array<int|string, string>
     */
    public function prices(array $tags): array;
}
