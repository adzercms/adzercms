<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\CartLine;
use AdzerCMS\Shop\Payment\Purchase;
use AdzerCMS\Shop\Total;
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

        $offers = $cuts = [];
        foreach ($this->discounts as $discount) {
            $offer = $discount->offer($purchase);
            if (null === $offer) {
                continue;
            }
            $offers[] = $offer;
            $cut = $purchase->at($offer->prices);
            if (0 !== Money::compare($cut->total, $purchase->total)) {
                $cuts[] = new Total($offer->title, Money::sub($cut->total, $purchase->total));
            }
            $purchase = $cut;
        }

        return new DiscountedPurchase($purchase, $offers, $cuts);
    }
}
