<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class CurrencySign implements TranslatableInterface
{
    public function __construct(private string $currency)
    {
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return (string) preg_replace('/[\p{Nd}\p{Z}]+/u', '', new Sum(0, false, $this->currency)->trans($translator, $locale));
    }
}
