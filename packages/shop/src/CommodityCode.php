<?php

declare(strict_types=1);

namespace AdzerCMS\Shop;

// ACMS-SHOP-0353
final class CommodityCode
{
    public const int LENGTH = 12;
    private const int TNVED = 10;
    private const string OKPD2 = '/^(\d{2})(\d{2})(\d{2})(\d{3})$/D';

    public static function parse(string $typed): ?string
    {
        $code = (string) preg_replace('/[\s.-]+/u', '', $typed);

        return match (true) {
            1 === preg_match(self::OKPD2, $code) => preg_replace(self::OKPD2, '$1.$2.$3.$4', $code),
            ctype_digit($code) && self::TNVED === \strlen($code) => $code,
            default => null,
        };
    }
}
