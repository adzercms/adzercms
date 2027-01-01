<?php

declare(strict_types=1);

namespace AdzerCMS\Theme\Tests;

use AdzerCMS\Contracts\Ui\MenuIcon;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

final class MenuIconTest extends KernelTestCase
{
    #[Group('ACMS-UI-0307')]
    public function testEveryIconOfTheListHasItsOwnGlyphAndLabel(): void
    {
        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);
        $template = $twig->createTemplate("{% import '@Theme/_icons.html.twig' as icons %}{{ icons.glyph(name) }}|{{ label|trans }}");
        $drawn = ['' => $template->render(['name' => '', 'label' => ''])];
        foreach (MenuIcon::cases() as $icon) {
            [$glyph, $label] = explode('|', $template->render(['name' => $icon->value, 'label' => $icon->label()]));
            self::assertStringStartsNotWith('core.icon.', $label);
            self::assertNotContains($label, array_keys($drawn), $icon->name);
            $drawn[$label] = trim($glyph);
        }

        self::assertSame($drawn, array_unique($drawn));
    }
}
