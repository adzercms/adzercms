<?php

declare(strict_types=1);

namespace AdzerCMS\Theme\Tests;

use AdzerCMS\Contracts\Ui\Cell;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

final class CellTest extends KernelTestCase
{
    #[Group('ACMS-UI-0109')]
    public function testCellDrawsTheShareTheHintAndTheIconOfAModule(): void
    {
        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);
        $drawn = static fn (Cell $cell): Crawler => new Crawler('<table><tr><td>'.$twig->createTemplate('{{ cell(cell) }}')->render(['cell' => $cell]).'</td></tr></table>');

        foreach (['limit-bar' => 0.5, 'limit-bar minus' => 0.95] as $class => $share) {
            self::assertSame($class, $drawn(new Cell('5 of 10', share: $share))->filter('progress')->attr('class'));
        }

        $hinted = $drawn(new Cell('2', 1, hint: [new Cell('first'), new Cell('second', -1)]));
        self::assertSame('2', $hinted->filter('.plus')->first()->text());
        self::assertSame('first<br><span class="minus">second</span>', $hinted->filter('.tip-text')->html());

        $signs = $drawn(new Cell('Used', strong: true, more: [new Cell('Allowed', icon: 'lock'), new Cell('Failed', -1, icon: 'lock')], icon: 'lock'))->filter('.glyph');
        self::assertSame(['glyph', 'glyph faint', 'glyph minus'], $signs->extract(['class']));
        self::assertSame(['Used', 'Allowed', 'Failed'], $signs->each(static fn (Crawler $sign): string => $sign->filter('svg + .tip-text')->text()));
    }

    #[Group('ACMS-UI-0272')]
    #[TestWith(['shop.example', 'shop|.example'])]
    #[TestWith(['mail@shop.example', 'mail@|shop|.example'])]
    #[TestWith(['/var/www/a&b', '/var/|www/|a&amp;b'])]
    #[TestWith(['https://shop.example/', 'https://shop|.example/'])]
    #[TestWith(['Done. Next', 'Done. Next'])]
    public function testFreeValueBreaksAtItsSeparators(string $value, string $pieces): void
    {
        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);

        self::assertSame('<span class="clip">'.str_replace('|', '<wbr>', $pieces).'</span>', $twig->createTemplate('{{ clip(value) }}')->render(['value' => $value]));
    }
}
