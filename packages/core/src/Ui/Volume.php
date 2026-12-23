<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

final readonly class Volume implements TranslatableInterface
{
    private const UNITS = ['byte', 'kilobyte', 'megabyte', 'gigabyte', 'terabyte'];
    private const STEP = 1024;

    private function __construct(private string $unit, private float $value)
    {
    }

    #[AsTwigFilter('volume')]
    public static function of(int $bytes): self
    {
        $value = (float) $bytes;
        $unit = 0;

        while ($value >= self::STEP && $unit < \count(self::UNITS) - 1) {
            $value /= self::STEP;
            ++$unit;
        }

        return new self(self::UNITS[$unit], round($value, $unit > 0 && round($value, 1) < 10 ? 1 : 0));
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return str_replace(' ', "\u{a0}", $translator->trans('core.volume', ['unit' => $this->unit, 'value' => $this->value], locale: $locale));
    }
}
