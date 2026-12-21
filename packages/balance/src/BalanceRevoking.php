<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Balance\Entity\LedgerEntry;

final readonly class BalanceRevoking
{
    public function __construct(public LedgerEntry $entry)
    {
    }
}
