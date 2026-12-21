<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Balance\Entity\LedgerEntry;

final readonly class BalanceCrediting
{
    public function __construct(public LedgerEntry $entry)
    {
    }
}
