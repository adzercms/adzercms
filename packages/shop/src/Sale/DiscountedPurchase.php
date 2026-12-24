<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Payment\Purchase;
use AdzerCMS\Shop\Total;

final readonly class DiscountedPurchase
{
    /**
     * @param list<DiscountOffer> $offers
     * @param list<Total>         $cuts
     */
    public function __construct(public Purchase $purchase, public array $offers = [], public array $cuts = [])
    {
    }

    public function refusal(): ?Refusal
    {
        return array_find($this->offers, static fn (DiscountOffer $offer): bool => null !== $offer->refusal)?->refusal;
    }

    public function settle(Order $order): void
    {
        foreach ($this->offers as $offer) {
            if (null !== $offer->step) {
                ($offer->step)($order);
            }
        }
    }
}
