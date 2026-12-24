<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Shop\Gtin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class GtinTest extends TestCase
{
    #[DataProvider('codes')]
    #[Group('ACMS-SHOP-0317')]
    public function testCodeIsTakenByItsLengthAndCheckDigit(string $typed, ?string $code): void
    {
        self::assertSame($code, Gtin::parse($typed));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function codes(): iterable
    {
        yield 'GTIN-8' => ['96385074', '96385074'];
        yield 'GTIN-12' => ['036000291452', '036000291452'];
        yield 'GTIN-13 as it is printed' => ['4 006381-333931', '4006381333931'];
        yield 'GTIN-14' => ['10614141000415', '10614141000415'];
        yield 'a wrong digit' => ['4006381333932', null];
        yield 'a length of no GTIN' => ['0000000000', null];
        yield 'a letter' => ['400638133393l', null];
    }
}
