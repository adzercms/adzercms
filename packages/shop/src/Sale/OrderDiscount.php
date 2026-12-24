<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Shop\Payment\Purchase;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface OrderDiscount
{
    public function offer(Purchase $purchase): ?DiscountOffer;
}
