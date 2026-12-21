<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations;

final class LegalForm
{
    private const SHORT = [
        'ОБЩЕСТВО С ОГРАНИЧЕННОЙ ОТВЕТСТВЕННОСТЬЮ' => 'ООО',
        'АКЦИОНЕРНОЕ ОБЩЕСТВО' => 'АО',
        'ПУБЛИЧНОЕ АКЦИОНЕРНОЕ ОБЩЕСТВО' => 'ПАО',
        'НЕПУБЛИЧНОЕ АКЦИОНЕРНОЕ ОБЩЕСТВО' => 'НАО',
        'ЗАКРЫТОЕ АКЦИОНЕРНОЕ ОБЩЕСТВО' => 'ЗАО',
        'ОТКРЫТОЕ АКЦИОНЕРНОЕ ОБЩЕСТВО' => 'ОАО',
        'ИНДИВИДУАЛЬНЫЙ ПРЕДПРИНИМАТЕЛЬ' => 'ИП',
        'КРЕСТЬЯНСКОЕ (ФЕРМЕРСКОЕ) ХОЗЯЙСТВО' => 'КФХ',
        'ПРОИЗВОДСТВЕННЫЙ КООПЕРАТИВ' => 'ПК',
        'ГОСУДАРСТВЕННОЕ УНИТАРНОЕ ПРЕДПРИЯТИЕ' => 'ГУП',
        'МУНИЦИПАЛЬНОЕ УНИТАРНОЕ ПРЕДПРИЯТИЕ' => 'МУП',
        'ФЕДЕРАЛЬНОЕ ГОСУДАРСТВЕННОЕ УНИТАРНОЕ ПРЕДПРИЯТИЕ' => 'ФГУП',
        'ГОСУДАРСТВЕННОЕ БЮДЖЕТНОЕ УЧРЕЖДЕНИЕ' => 'ГБУ',
        'ГОСУДАРСТВЕННОЕ АВТОНОМНОЕ УЧРЕЖДЕНИЕ' => 'ГАУ',
        'ГОСУДАРСТВЕННОЕ КАЗЕННОЕ УЧРЕЖДЕНИЕ' => 'ГКУ',
        'МУНИЦИПАЛЬНОЕ БЮДЖЕТНОЕ УЧРЕЖДЕНИЕ' => 'МБУ',
        'МУНИЦИПАЛЬНОЕ АВТОНОМНОЕ УЧРЕЖДЕНИЕ' => 'МАУ',
        'МУНИЦИПАЛЬНОЕ КАЗЕННОЕ УЧРЕЖДЕНИЕ' => 'МКУ',
        'ФЕДЕРАЛЬНОЕ ГОСУДАРСТВЕННОЕ БЮДЖЕТНОЕ УЧРЕЖДЕНИЕ' => 'ФГБУ',
        'ФЕДЕРАЛЬНОЕ ГОСУДАРСТВЕННОЕ АВТОНОМНОЕ УЧРЕЖДЕНИЕ' => 'ФГАУ',
        'ФЕДЕРАЛЬНОЕ ГОСУДАРСТВЕННОЕ КАЗЕННОЕ УЧРЕЖДЕНИЕ' => 'ФГКУ',
        'АВТОНОМНАЯ НЕКОММЕРЧЕСКАЯ ОРГАНИЗАЦИЯ' => 'АНО',
        'НЕКОММЕРЧЕСКОЕ ПАРТНЕРСТВО' => 'НП',
        'ТОВАРИЩЕСТВО СОБСТВЕННИКОВ ЖИЛЬЯ' => 'ТСЖ',
        'ТОВАРИЩЕСТВО СОБСТВЕННИКОВ НЕДВИЖИМОСТИ' => 'ТСН',
        'САДОВОДЧЕСКОЕ НЕКОММЕРЧЕСКОЕ ТОВАРИЩЕСТВО' => 'СНТ',
    ];

    public static function short(string $name): string
    {
        $forms = implode('|', array_map(
            static fn (string $full): string => str_replace(' ', '\s+', preg_quote($full, '/')),
            array_keys(self::SHORT),
        ));

        if (1 !== preg_match('/^\s*('.$forms.')(?:\s+|(?=["«])|$)(.*)$/isu', $name, $found)) {
            return $name;
        }

        return rtrim(self::SHORT[mb_strtoupper((string) preg_replace('/\s+/u', ' ', $found[1]))].' '.$found[2]);
    }

    public static function full(string $name): string
    {
        $shorts = array_values(self::SHORT);
        usort($shorts, static fn (string $left, string $right): int => mb_strlen($right) <=> mb_strlen($left));
        $forms = implode('|', array_map(static fn (string $short): string => preg_quote($short, '/'), $shorts));

        if (1 !== preg_match('/^\s*('.$forms.')(?:\s+|(?=["«])|$)(.*)$/su', $name, $found)) {
            return $name;
        }

        $full = mb_strtolower((string) array_search($found[1], self::SHORT, true));

        return rtrim(mb_strtoupper(mb_substr($full, 0, 1)).mb_substr($full, 1).' '.$found[2]);
    }
}
