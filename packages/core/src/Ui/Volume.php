<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

final readonly class Volume implements TranslatableInterface
{
    public const MEBIBYTE = self::STEP ** 2;

    private const UNITS = ['byte', 'kilobyte', 'megabyte', 'gigabyte', 'terabyte'];
    private const GIGABYTE = 3;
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

    // ACMS-CORE-1387
    public static function ample(int $bytes): self
    {
        return self::within($bytes, $bytes);
    }

    public static function within(int $bytes, int $limit): self
    {
        return new self(self::UNITS[self::scale($limit)], self::portion($bytes, $limit));
    }

    public static function portion(int $bytes, int $limit): float
    {
        $divisor = self::divisor($limit);

        return round($bytes / $divisor, $limit / $divisor < 10 ? 2 : 1);
    }

    public static function divisor(int $limit): int
    {
        return self::STEP ** self::scale($limit);
    }

    private static function scale(int $limit): int
    {
        return max(self::GIGABYTE, self::unit($limit));
    }

    private static function unit(int $bytes): int
    {
        $unit = 0;

        while ($bytes >= self::STEP ** ($unit + 1) && $unit < \count(self::UNITS) - 1) {
            ++$unit;
        }

        return $unit;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return str_replace(' ', "\u{a0}", $translator->trans('core.volume', ['unit' => $this->unit, 'value' => $this->value], locale: $locale));
    }
}
