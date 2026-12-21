<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Account;

use Twig\Attribute\AsTwigFilter;

final class Hostname
{
    public static function ascii(string $name): string
    {
        $name = self::bare($name);
        $ascii = '' === $name ? false : idn_to_ascii($name, \IDNA_NONTRANSITIONAL_TO_ASCII, \INTL_IDNA_VARIANT_UTS46);

        return false === $ascii ? $name : $ascii;
    }

    #[AsTwigFilter('idn')]
    public static function unicode(string $name): string
    {
        $name = self::bare($name);
        $unicode = '' === $name ? false : idn_to_utf8($name, \IDNA_NONTRANSITIONAL_TO_UNICODE, \INTL_IDNA_VARIANT_UTS46);

        return false === $unicode ? $name : $unicode;
    }

    public static function isFqdn(string $name): bool
    {
        $ascii = self::ascii($name);
        $tld = substr((string) strrchr($ascii, '.'), 1);

        return '' !== $tld && !ctype_digit($tld) && false !== filter_var($ascii, \FILTER_VALIDATE_DOMAIN, \FILTER_FLAG_HOSTNAME);
    }

    /** @psalm-taint-escape ssrf */
    public static function host(string $name): ?string
    {
        $ascii = self::ascii($name);

        return self::isFqdn($ascii) || false !== filter_var($ascii, \FILTER_VALIDATE_IP) ? $ascii : null;
    }

    public static function relative(string $name, string $zone): string
    {
        $name = self::unicode($name);
        $zone = self::unicode($zone);

        if ('' === $name || '@' === $name || $name === $zone) {
            return '';
        }

        return str_ends_with($name, '.'.$zone) ? mb_substr($name, 0, -mb_strlen($zone) - 1) : $name;
    }

    private static function bare(string $name): string
    {
        return mb_strtolower(rtrim(trim($name), '.'));
    }
}
