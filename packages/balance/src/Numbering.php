<?php

declare(strict_types=1);

namespace AdzerCMS\Balance;

final class Numbering
{
    public const DIGITS = 6;
    public const ROUTE = '[a-z][a-z\d]*';

    public static function shaped(string $prefix, string $value): bool
    {
        return 1 === preg_match('/^'.preg_quote($prefix, '/').'\d{'.self::DIGITS.'}$/', $value);
    }

    /** @param iterable<string|null> $taken */
    public static function next(string $prefix, iterable $taken): string
    {
        $pattern = '/^'.preg_quote($prefix, '/').'(\d{1,9})$/';
        $last = 0;

        foreach ($taken as $number) {
            if (1 === preg_match($pattern, (string) $number, $found)) {
                $last = max($last, (int) $found[1]);
            }
        }

        return $prefix.str_pad((string) ($last + 1), self::DIGITS, '0', \STR_PAD_LEFT);
    }
}
