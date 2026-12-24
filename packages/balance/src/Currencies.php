<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

use AdzerCMS\Core\Ui\Money;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Attribute\AsTwigFunction;

// ACMS-BAL-0019
final readonly class Currencies
{
    /** @param iterable<AddressCurrency> $sources */
    public function __construct(
        #[AutowireIterator(AddressCurrency::class)]
        private iterable $sources,
    ) {
    }

    #[AsTwigFunction('balance_currency')]
    public function current(): string
    {
        return $this->source()[1] ?? Money::CURRENCY;
    }

    public function native(): bool
    {
        return Money::CURRENCY === $this->current();
    }

    /** @return list<string> */
    public function used(): array
    {
        $used = [Money::CURRENCY];
        foreach ($this->sources as $source) {
            array_push($used, ...$source->used());
        }

        return array_values(array_unique($used));
    }

    public function into(string $rubles): ?string
    {
        $found = $this->source();

        return null === $found ? Money::normalize($rubles) : $found[0]->into($found[1], $rubles);
    }

    public function rubles(string $sum): ?string
    {
        $found = $this->source();

        return null === $found ? Money::normalize($sum) : $found[0]->rubles($found[1], $sum);
    }

    /** @return array{AddressCurrency, string}|null */
    private function source(): ?array
    {
        foreach ($this->sources as $source) {
            $currency = $source->current();
            if (null !== $currency) {
                return [$source, $currency];
            }
        }

        return null;
    }
}
