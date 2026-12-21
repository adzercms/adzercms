<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Contracts\Notice\Event;

enum BalanceEvent: string implements Event
{
    case PaymentReceived = 'balance.event.payment_received';
    case PaymentRevoked = 'balance.event.payment_revoked';

    public function key(): string
    {
        return $this->value;
    }

    public function template(): string
    {
        return match ($this) {
            self::PaymentReceived => '@Balance/notice/payment_received',
            self::PaymentRevoked => '@Balance/notice/payment_revoked',
        };
    }

    public function awaited(): bool
    {
        return false;
    }
}
