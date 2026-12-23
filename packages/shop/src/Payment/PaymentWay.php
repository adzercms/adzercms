<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Payment;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Shop\Entity\Order;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\Translation\TranslatableInterface;

#[AutoconfigureTag]
interface PaymentWay
{
    public function key(): string;

    public function label(): TranslatableInterface;

    public function prepaid(): bool;

    /** @return list<PaymentChoice>|Refusal */
    public function choices(Purchase $purchase): array|Refusal;

    public function pledge(Purchase $purchase, ?string $option): Pledge;

    /** @param \Closure(bool $returned=): bool $write */
    public function cancel(Order $order, \Closure $write): Cancellation|Refusal;
}
