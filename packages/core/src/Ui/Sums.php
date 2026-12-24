<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

final readonly class Sums
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    #[AsTwigFilter('money')]
    public function of(string|float|int $value, string $currency = Money::CURRENCY): string
    {
        return Money::of($value, $currency)->trans($this->translator);
    }

    #[AsTwigFilter('precise')]
    public function precise(string|float|int $value, string $currency = Money::CURRENCY): string
    {
        return Money::precise($value, $currency)->trans($this->translator);
    }

    #[AsTwigFilter('currency_sign')]
    public function sign(string $currency): string
    {
        return new CurrencySign($currency)->trans($this->translator);
    }
}
