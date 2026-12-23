<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Order;

interface ClosedByReceipt extends PaymentWay
{
    public function handOver(Order $order): ?Refusal;

    public function reopen(Order $order): void;
}
