<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

use AdzerCMS\Balance\LedgerKinds;

final readonly class OrderEntries implements LedgerKinds
{
    public function kinds(): array
    {
        return OrderEntry::cases();
    }
}
