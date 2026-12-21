<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface LedgerKinds
{
    /** @return list<LedgerKind> */
    public function kinds(): array;
}
