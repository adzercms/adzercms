<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Tests\Fixture;

use AdzerCMS\Balance\SuggestedTopUp;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\Money;

final readonly class Fee implements SuggestedTopUp
{
    public function __construct(private string $amount)
    {
    }

    public function amount(User $user, string $currency): string
    {
        return Money::CURRENCY === $currency ? $this->amount : '0';
    }
}
