<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui;

use AdzerCMS\Core\Tests\Container;
use AdzerCMS\Core\Ui\Volume;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Twig\Environment;

final class VolumeTest extends KernelTestCase
{
    use Container;

    #[Group('ACMS-CORE-1286')]
    #[DataProvider('volumes')]
    public function testVolumeGoesInItsUnitWithATenthBelowTen(string $locale, int $bytes, string $shown): void
    {
        self::service(LocaleAwareInterface::class, 'translator')->setLocale($locale);

        self::assertSame($shown, self::service(Environment::class, 'twig')->createTemplate('{{ bytes|volume|trans }}')->render(['bytes' => $bytes]));
    }

    #[Group('ACMS-CORE-1387')]
    #[DataProvider('parts')]
    public function testPartOfALimitGoesInTheUnitOfTheLimitFromAGigabyte(int $mebibytes, int $limit, string $shown): void
    {
        self::service(LocaleAwareInterface::class, 'translator')->setLocale('ru');

        self::assertSame($shown, self::service(Environment::class, 'twig')->createTemplate('{{ part|trans }}')->render([
            'part' => Volume::within($mebibytes * Volume::MEBIBYTE, $limit * Volume::MEBIBYTE),
        ]));
    }

    /** @return iterable<string, array{int, int, string}> */
    public static function parts(): iterable
    {
        yield 'a tenth of a wide limit' => [512, 64 * 1024, "0,5\u{a0}ГБ"];
        yield 'a hundredth below ten' => [317, 5 * 1024, "0,31\u{a0}ГБ"];
        yield 'a limit below the gigabyte' => [512, 512, "0,5\u{a0}ГБ"];
        yield 'a limit of terabytes' => [1536 * 1024, 2 * 1024 ** 2, "1,5\u{a0}ТБ"];
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function volumes(): iterable
    {
        yield 'below the step' => ['ru', 1023, "1\u{a0}023\u{a0}Б"];
        yield 'at the step' => ['ru', 1024, "1\u{a0}кБ"];
        yield 'with a tenth' => ['en', 1536, "1.5\u{a0}kB"];
        yield 'ten and more' => ['ru', (int) (9.96 * 1024 ** 2), "10\u{a0}МБ"];
        yield 'past the last unit' => ['ru', 2048 * 1024 ** 4, "2\u{a0}048\u{a0}ТБ"];
    }
}
