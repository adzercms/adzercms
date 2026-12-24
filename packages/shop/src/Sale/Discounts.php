<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Core\Ui\Money;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

// ACMS-SHOP-0246
final readonly class Discounts
{
    /** @param iterable<ProductDiscount> $discounts */
    public function __construct(
        #[AutowireIterator(ProductDiscount::class)]
        private iterable $discounts,
    ) {
    }

    /**
     * @param array<int|string, PriceTag> $tags
     *
     * @return array<int|string, string>
     */
    public function of(array $tags): array
    {
        $listed = array_values($tags);
        if ([] === $listed) {
            return [];
        }

        $prices = [];
        foreach ($this->discounts as $discount) {
            foreach ($discount->prices($listed) as $key => $price) {
                if (Money::isPositive($price) && -1 === Money::compare($price, $prices[$key] ?? $tags[$key]->price)) {
                    $prices[$key] = Money::normalize($price);
                }
            }
        }

        return $prices;
    }
}
