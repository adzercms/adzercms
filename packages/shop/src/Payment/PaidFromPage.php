<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Order;

interface PaidFromPage extends PaymentWay
{
    public function ready(): bool;

    public function offer(Order $order): string|Refusal;
}
