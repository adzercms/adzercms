<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

final readonly class EntryKinds implements LedgerKinds
{
    public function kinds(): array
    {
        return EntryKind::cases();
    }
}
