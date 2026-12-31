<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui;

use AdzerCMS\Contracts\Ui\Fragment;
use AdzerCMS\Core\Analytics\ConsentHead;
use AdzerCMS\Core\Tests\Ui\Fixture\Masthead;
use AdzerCMS\Core\Tests\Ui\Fixture\Spot;
use AdzerCMS\Core\Ui\Fragments;
use AdzerCMS\Core\Ui\OwnersPass;
use AdzerCMS\Core\Ui\PageTabs;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class OwnersPassTest extends TestCase
{
    private const FIXED = 'fixed';
    private const ALIEN = 'alien';
    private const STATED = 'stated';

    #[Group('ACMS-CORE-1401')]
    public function testShownPlaceCreatesItsServicesAndTheOnesNamingItByTheirState(): void
    {
        $container = new ContainerBuilder();
        $container->register(PageTabs::class, PageTabs::class);
        $container->register(Fragments::class, Fragments::class)->setPublic(true);
        $container->register(self::STATED, Spot::class)->setPublic(true)->setProperty('place', Fragment::TOP)->addTag(Fragment::class);
        $container->register(self::ALIEN, ConsentHead::class)->setPublic(true)->addTag(Fragment::class);
        $container->register(self::FIXED, Masthead::class)->setPublic(true)->addTag(Fragment::class, ['priority' => 1]);
        $container->addCompilerPass(new OwnersPass());
        $container->compile();
        $fragments = $container->get(Fragments::class);
        self::assertInstanceOf(Fragments::class, $fragments);

        self::assertFalse($fragments->declares(Fragment::END));
        self::assertSame([false, false, true], self::created($container), 'a place without services asks only the ones naming it by their state');

        self::assertSame(['@Theme/_brand.html.twig', Spot::TEMPLATE], array_column($fragments->of(Fragment::TOP), 'template'));
        self::assertSame([true, false, true], self::created($container));
    }

    /** @return list<bool> */
    private static function created(ContainerBuilder $container): array
    {
        return array_map($container->initialized(...), [self::FIXED, self::ALIEN, self::STATED]);
    }
}
