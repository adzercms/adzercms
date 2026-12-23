<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

final readonly class OfferedPayment
{
    public function __construct(public PaymentWay $way, public PaymentChoice $choice)
    {
    }

    public function value(): string
    {
        return null === $this->choice->option ? $this->way->key() : $this->way->key().'.'.$this->choice->option;
    }
}
