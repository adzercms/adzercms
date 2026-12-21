<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Core\Entity\User;

final readonly class BalanceAdjusted
{
    public function __construct(public User $user)
    {
    }
}
