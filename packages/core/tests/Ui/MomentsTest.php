<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui;

use AdzerCMS\Core\Tests\Container;
use AdzerCMS\Core\Text\ShownTexts;
use AdzerCMS\Core\Ui\Moments;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MomentsTest extends KernelTestCase
{
    use Container;

    private const TEXT = 'core.moment.day';

    /** @param list<string> $shown */
    #[Group('ACMS-UI-0283')]
    #[TestWith(['ru', ['31.12.2026', '01.01.2027']])]
    #[TestWith(['en', ['12/31/2026', '01/01/2027']])]
    public function testMomentsGoByTheTextOfTheReaderLeftAmongTheShown(string $locale, array $shown): void
    {
        $texts = self::service(ShownTexts::class);
        $texts->setLocale($locale);
        $texts->open();

        $moments = self::service(Moments::class)->of(array_map(static fn (string $day): int => new \DateTimeImmutable($day)->getTimestamp(), ['2026-12-31', '2027-01-01']), self::TEXT);

        self::assertSame([$shown, [['messages', self::TEXT]]], [$moments, $texts->close()]);
    }

    #[Group('ACMS-UI-0283')]
    public function testSeriesOfAnotherLocaleOrOtherMomentsIsLabelledAnew(): void
    {
        $texts = self::service(ShownTexts::class);
        $moments = self::service(Moments::class);
        $day = new \DateTimeImmutable('2026-12-31')->getTimestamp();
        $next = new \DateTimeImmutable('2027-01-01')->getTimestamp();

        $labelled = [];
        foreach ([['ru', $day], ['ru', $day], ['en', $day], ['en', $next]] as [$locale, $at]) {
            $texts->setLocale($locale);
            $labelled[] = $moments->of([$at], self::TEXT);
        }

        self::assertSame([['31.12.2026'], ['31.12.2026'], ['12/31/2026'], ['01/01/2027']], $labelled);
    }
}
