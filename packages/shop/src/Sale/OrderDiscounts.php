<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Shop\CartLine;
use AdzerCMS\Shop\Payment\Purchase;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class OrderDiscounts
{
    /** @param iterable<OrderDiscount> $discounts */
    public function __construct(
        #[AutowireIterator(OrderDiscount::class)]
        private iterable $discounts,
    ) {
    }

    public function apply(Purchase $purchase): DiscountedPurchase
    {
        if ([] === $purchase->lines || array_any($purchase->lines, static fn (CartLine $line): bool => null !== $line->offer->terms->refusal)) {
            return new DiscountedPurchase($purchase);
        }

        $offers = [];
        foreach ($this->discounts as $discount) {
            $offer = $discount->offer($purchase);
            if (null !== $offer) {
                $offers[] = $offer;
                $purchase = $purchase->at($offer->prices);
            }
        }

        return new DiscountedPurchase($purchase, $offers);
    }
}
