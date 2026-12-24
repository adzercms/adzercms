<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Sale;

use AdzerCMS\Core\Ui\Money;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

// ACMS-SHOP-0333
final readonly class Exchange
{
    /** @param iterable<CurrencyRates> $sources */
    public function __construct(
        #[AutowireIterator(CurrencyRates::class)]
        private iterable $sources,
    ) {
    }

    public function into(string $currency, string $rubles): ?string
    {
        if (Money::CURRENCY === $currency || Money::isZero($rubles)) {
            return Money::normalize($rubles);
        }

        $rate = $this->rate($currency);

        return null === $rate ? null : Money::wholeUp(Money::portion($rubles, '1', $rate, \RoundingMode::PositiveInfinity));
    }

    public function rubles(string $currency, string $sum): ?string
    {
        $rate = Money::CURRENCY === $currency ? '1' : $this->rate($currency);

        return null === $rate ? null : Money::times($sum, $rate);
    }

    private function rate(string $currency): ?string
    {
        foreach ($this->sources as $source) {
            $rate = $source->rate($currency);
            if (null !== $rate) {
                return $rate;
            }
        }

        return null;
    }
}
