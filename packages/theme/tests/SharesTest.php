<?php

declare(strict_types=1);

namespace AdzerCMS\Theme\Tests;

use AdzerCMS\Core\Tests\Container;
use AdzerCMS\Core\Ui\ChartTone;
use AdzerCMS\Core\Ui\Volume;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

use function Symfony\Component\Translation\t;

final class SharesTest extends KernelTestCase
{
    use Container;

    /** @return iterable<string, array{list<int>, list<array{string, string}>}> */
    public static function wholes(): iterable
    {
        yield 'shares of a whole' => [[256, 128, 640], [['25 100', '0'], ['12.5 100', '-25'], ['62.5 100', '-37.5']]];
        yield 'nothing taken' => [[0, 0, 0], [['0 100', '0'], ['0 100', '0'], ['0 100', '0']]];
    }

    /**
     * @param list<int>                   $values
     * @param list<array{string, string}> $arcs
     */
    #[Group('ACMS-UI-0240')]
    #[Group('ACMS-UI-0273')]
    #[DataProvider('wholes')]
    public function testArcOfAShareFollowsThePreviousOnesAndItsLegendNamesTheValue(array $values, array $arcs): void
    {
        [$files, $mail, $free] = $values;

        $ring = new Crawler(self::service(Environment::class, 'twig')->render('@Theme/_shares.html.twig', [
            'taken' => Volume::of($files + $mail),
            'shares' => [
                ['label' => t('core.state.archived'), 'value' => $files, 'text' => Volume::of($files)],
                ['label' => t('core.state.archived'), 'value' => $mail, 'text' => Volume::of($mail), 'tone' => ChartTone::Yellow],
                ['label' => t('core.state.archived'), 'value' => $free, 'text' => Volume::of($free), 'rest' => true],
            ],
        ]));

        self::assertSame($arcs, $ring->filter('.shares-arc')->extract(['stroke-dasharray', 'stroke-dashoffset']));
        self::assertSame(
            array_map(static fn (int $value): string => self::phrase(Volume::of($value)), $values),
            $ring->filter('.share-value')->each(static fn (Crawler $value): string => $value->text(normalizeWhitespace: false)),
        );
        self::assertSame(self::phrase(Volume::of($files + $mail)), $ring->filter('.shares-taken')->text(normalizeWhitespace: false));
        $tones = ['--tone: var(--tone-1)', '--tone: var(--tone-7)', '--tone: var(--shares-rest)'];
        self::assertSame([$tones, $tones], [$ring->filter('.shares-arc')->extract(['style']), $ring->filter('.share')->extract(['style'])], 'a share has the tone it names or the tone of its place, the rest has its own');
    }
}
