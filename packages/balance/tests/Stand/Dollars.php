<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Tests\Stand;

use AdzerCMS\Balance\AddressCurrency;
use AdzerCMS\Core\Site\Zones;
use AdzerCMS\Core\Ui\Money;

final class Dollars implements AddressCurrency
{
    public const string CURRENCY = 'USD';

    public bool $open = false;
    public ?string $rate = null;

    public function __construct(private readonly Zones $zones)
    {
    }

    public function current(): ?string
    {
        return $this->open && null !== $this->zones->current() ? self::CURRENCY : null;
    }

    public function used(): array
    {
        return $this->open ? [self::CURRENCY] : [];
    }

    public function into(string $currency, string $rubles): ?string
    {
        return null === $this->rate ? null : Money::wholeUp(Money::divide($rubles, $this->rate));
    }

    public function rubles(string $currency, string $sum): ?string
    {
        return null === $this->rate ? null : Money::times($sum, $this->rate);
    }
}
