<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

use function Symfony\Component\Translation\t;

final readonly class Volume implements TranslatableInterface
{
    public const MEBIBYTE = self::STEP ** 2;

    private const UNITS = ['byte', 'kilobyte', 'megabyte', 'gigabyte', 'terabyte'];
    private const STEP = 1024;

    private function __construct(private string $unit, private float $value)
    {
    }

    #[AsTwigFilter('volume')]
    public static function of(int $bytes): self
    {
        $unit = self::unit($bytes);
        $value = $bytes / self::STEP ** $unit;

        return new self(self::UNITS[$unit], round($value, $unit > 0 && round($value, 1) < 10 ? 1 : 0));
    }

    // ACMS-UI-0251
    /** @return array{int, TranslatableInterface} */
    public static function scale(int $bytes, bool $whole): array
    {
        $unit = self::unit($bytes, $whole);

        return [self::STEP ** $unit, t('core.volume_unit', ['unit' => self::UNITS[$unit]])];
    }

    private static function unit(int $bytes, bool $whole = false): int
    {
        $unit = 0;

        while ($bytes >= self::STEP ** ($unit + 1) && $unit < \count(self::UNITS) - 1 && (!$whole || 0 === $bytes % self::STEP ** ($unit + 1))) {
            ++$unit;
        }

        return $unit;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return str_replace(' ', "\u{a0}", $translator->trans('core.volume', ['unit' => $this->unit, 'value' => $this->value], locale: $locale));
    }
}
