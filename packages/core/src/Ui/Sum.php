<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class Sum implements TranslatableInterface
{
    private const PATTERN = '{0, number, ::currency/%s unit-width-narrow rounding-mode-half-up %s}';
    private const WHOLE = 'precision-integer';
    private const KOPECKS = 'precision-currency-standard/w';

    public function __construct(
        private string|float|int $value,
        private bool $kopecks = false,
        private string $currency = Money::CURRENCY,
    ) {
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        /** @var array<string, array<string, \MessageFormatter>> $formatters */
        static $formatters = [];
        $locale ??= $translator->getLocale();
        $pattern = \sprintf(self::PATTERN, $this->currency, $this->kopecks ? self::KOPECKS : self::WHOLE);
        $formatter = $formatters[$locale][$pattern] ??= new \MessageFormatter($locale, $pattern);

        return $formatter->format([(float) $this->value])
            ?: throw new \LogicException(\sprintf('ICU refused the sum pattern %s', $pattern));
    }
}
