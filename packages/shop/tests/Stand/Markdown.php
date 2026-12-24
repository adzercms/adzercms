<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests\Stand;

use AdzerCMS\Shop\Sale\PriceTag;
use AdzerCMS\Shop\Sale\ProductDiscount;

final class Markdown implements ProductDiscount
{
    public const FIRST = 'shop.markdown.first';
    public const SECOND = 'shop.markdown.second';

    /** @var (\Closure(PriceTag): ?string)|null */
    public ?\Closure $price = null;

    public function prices(array $tags): array
    {
        $prices = [];
        foreach ($tags as $tag) {
            $price = null === $this->price ? null : ($this->price)($tag);
            if (null !== $price) {
                $prices[$tag->key()] = $price;
            }
        }

        return $prices;
    }
}
