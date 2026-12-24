<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

// ACMS-BAL-0019
#[AutoconfigureTag]
interface AddressCurrency
{
    public function current(): ?string;

    /** @return list<string> */
    public function used(): array;

    public function into(string $currency, string $rubles): ?string;

    public function rubles(string $currency, string $sum): ?string;
}
