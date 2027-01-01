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

        $warned = $drawn(new Cell('Valid', 1, warning: 'Ends soon', icon: 'lock'));
        self::assertSame([['glyph warned', 'Valid. Ends soon']], $warned->filter('.glyph')->extract(['class', 'aria-label']));
        self::assertSame(['Valid<br>Ends soon', 0], [$warned->filter('.tip-text')->html(), $warned->filter('.tip.mark')->count()]);
    }

    #[Group('ACMS-UI-0031')]
    #[TestWith([true, false])]
    #[TestWith([false, false])]
    #[TestWith([true, true])]
    public function testSwitchTellsItsStateAndSendsItOnlyWhenItMayBeChanged(bool $on, bool $disabled): void
    {
        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);

        $switch = new Crawler($twig->render('@Theme/_switch.html.twig', ['name' => 'on', 'on' => $on, 'tip' => 'on', 'disabled' => $disabled]));
        $box = $switch->filter('input[type="checkbox"]');
        self::assertSame([$on ? 1 : 0, $disabled ? 1 : 0], [$box->filter('[checked]')->count(), $box->filter('[disabled]')->count()]);
        self::assertSame($disabled ? [] : ['on', 'on'], $switch->filter('input[name]')->extract(['name']));
        self::assertSame(array_fill(0, 2, $on ? 'yes' : 'no'), [$box->attr('aria-label'), $switch->filter('.switch > .tip-text')->text()]);
    }

    #[Group('ACMS-UI-0288')]
    #[TestWith(['/www/shop.example/public', '/www/shop.exam', 'ple/public'])]
    #[TestWith(['/www', '', '/www'])]
    public function testPathKeepsItsEndAndIsCopiedWhole(string $path, string $head, string $end): void
    {
        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);

        $drawn = new Crawler($twig->render('@Theme/_path.html.twig', ['id' => 'root', 'value' => $path]));
        self::assertSame([$head, $end], $drawn->filter('.path-text > :not(.tip-text)')->extract(['_text']));
        self::assertSame($path, $drawn->filter((string) $drawn->filter('button[aria-label]')->attr('data-copy'))->text());
    }

    #[Group('ACMS-UI-0019')]
    #[Group('ACMS-UI-0306')]
    public function testNoteOfARecordIsOneWholeLineAndAnEmptyOneTakesNoPlace(): void
    {
        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);
        $drawn = static fn (string $value): string => $twig->createTemplate('{{ caption(value) }}|{{ line(value) }}')->render(['value' => $value]);

        $note = 'Router of <the> far house on the hill';
        $text = '<span class="line-text">'.htmlspecialchars($note).'</span>';
        self::assertSame('<span class="line muted">'.$text.'</span>|<span class="line">'.$text.'</span>', $drawn($note));
        self::assertSame('|—', $drawn(' '));
    }

    #[Group('ACMS-UI-0290')]
    public function testNameIsOneWholeTextWithoutACopyButton(): void
    {
        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);

        $drawn = new Crawler($twig->render('@Theme/_path.html.twig', ['value' => 'backend.shop.example', 'name' => true]));
        self::assertSame(['backend.shop.example', 'backend.shop.example', 0], [$drawn->filter('strong')->text(), $drawn->filter('.path-text > .tip-text')->text(), $drawn->filter('button')->count()]);
    }

    #[Group('ACMS-UI-0272')]
    #[TestWith(['shop.example', 'shop|.example'])]
    #[TestWith(['mail@shop.example', 'mail@|shop|.example'])]
    #[TestWith(['/var/www/a&b', '/var/|www/|a&amp;b'])]
    #[TestWith(['https://shop.example/', 'https://shop|.example/'])]
    #[TestWith(['h1_shop', 'h1_|shop'])]
    #[TestWith(['Done. Next', 'Done. Next'])]
    public function testFreeValueBreaksAtItsSeparators(string $value, string $pieces): void
    {
        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);

        self::assertSame('<span class="clip">'.str_replace('|', '<wbr>', $pieces).'</span>', $twig->createTemplate('{{ clip(value) }}')->render(['value' => $value]));
    }
}
