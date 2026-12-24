<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

// ACMS-SHOP-0317
final class Gtin
{
    public const int LENGTH = 14;
    private const array LENGTHS = [8, 12, 13, self::LENGTH];

    public static function parse(string $typed): ?string
    {
        $code = (string) preg_replace('/[\s-]+/u', '', $typed);
        if (!ctype_digit($code) || !\in_array(\strlen($code), self::LENGTHS, true)) {
            return null;
        }

        $sum = 0;
        foreach (array_reverse(str_split($code)) as $place => $digit) {
            $sum += (int) $digit * (0 === $place % 2 ? 1 : 3);
        }

        return 0 === $sum % 10 ? $code : null;
    }
}
