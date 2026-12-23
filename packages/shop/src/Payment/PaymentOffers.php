<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Contracts\Refusal;

final readonly class PaymentOffers
{
    /**
     * @param list<OfferedPayment> $payments
     * @param list<Refusal>        $refusals
     */
    public function __construct(public array $payments, public array $refusals)
    {
    }
}
