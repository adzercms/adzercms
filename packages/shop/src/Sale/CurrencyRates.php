<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface CurrencyRates
{
    public function rate(string $currency): ?string;
}
