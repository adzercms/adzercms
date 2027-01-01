<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui;

use AdzerCMS\Contracts\Ui\AdminSection;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuCatalog;
use AdzerCMS\Contracts\Ui\MenuIcon;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\Menus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\IdentityTranslator;

use function Symfony\Component\Translation\t;

final class MenusTest extends SchemaTestCase
{
    /** @return iterable<string, array{string, list<string>}> */
    public static function routes(): iterable
    {
        yield 'own route over a shorter prefix of another item' => ['admin_bank_transfers', ['admin_bank_transfers']];
        yield 'longest prefix' => ['admin_bank_transfer', ['admin_bank_transfers']];
        yield 'shorter prefix alone' => ['admin_bank_consent', ['admin_invoices']];
        yield 'no item' => ['admin_users', []];
    }

    /** @param list<string> $active */
    #[Group('ACMS-CORE-0025')]
    #[DataProvider('routes')]
    public function testOneItemOfAreaIsCurrent(string $route, array $active): void
    {
        $menu = new class implements Menu {
            public function items(Area $area): array
            {
                return [
                    new MenuItem('admin_invoices', t('invoices'), 400, ['admin_invoice', 'admin_bank']),
                    new MenuItem('admin_bank_transfers', t('transfers'), 590, ['admin_bank_transfer']),
                ];
            }
        };
        $requests = new RequestStack();
        $requests->push(new Request(attributes: ['_route' => $route]));

        $items = self::menus($menu, $requests)->entries(Area::Admin);

        self::assertSame($active, array_values(array_map(
            static fn (array $entry): string => $entry['item']->route,
            array_filter($items, static fn (array $entry): bool => $entry['active']),
        )));
    }

    #[Group('ACMS-UI-0253')]
    #[Group('ACMS-UI-0066')]
    #[Group('ACMS-CORE-1103')]
    public function testItemsGoToTheGroupOfTheirAreaUnderTheGroupsOfServices(): void
    {
        $menu = new class implements Menu {
            public function items(Area $area): array
            {
                return Area::Admin === $area ? [
                    new MenuItem('admin_nodes', t('nodes'), 299),
                    new MenuItem('admin_dashboard', t('dashboard'), 0),
                    new MenuItem('admin_domains', t('domains'), 200),
                    new MenuItem('admin_finance', t('finance'), 300),
                ] : [
                    new MenuItem('cabinet_account', t('home'), 0, icon: 'home', bar: true),
                    new MenuItem('cabinet_sites', t('sites'), 35, group: t('hosting'), icon: 'globe', bar: true),
                    new MenuItem('cabinet_backups', t('backups'), 170, group: t('hosting'), icon: 'restore'),
                    new MenuItem('cabinet_mirrors', t('mirrors'), 80, group: t('mirror')),
                ];
            }
        };
        $menus = self::menus($menu, new RequestStack());
        $routes = static fn (array $entries): array => array_map(static fn (array $entry): string => $entry['item']->route, $entries);
        $groups = static fn (Area $area): array => array_map(
            static fn (array $group): array => [$group['group']->trans(new IdentityTranslator()), $routes($group['items'])],
            $menus->of($area->value),
        );

        self::assertSame([['core.menu.admin', ['admin_dashboard', 'admin_domains', 'admin_nodes', 'admin_finance']]], $groups(Area::Admin));
        self::assertSame([
            ['hosting', ['cabinet_sites', 'cabinet_backups']],
            ['mirror', ['cabinet_mirrors']],
            ['core.menu.record', ['cabinet_account']],
        ], $groups(Area::Cabinet));
        self::assertSame(['cabinet_account', 'cabinet_sites'], $routes($menus->bar(Area::Cabinet->value)), 'the bottom bar takes the items marked for it by the weight over the groups');
    }

    /** @return iterable<string, array{string, array<string, string>, list<string>, list<string>}> */
    public static function sections(): iterable
    {
        yield 'page of a tab' => ['admin_load', ['_locale' => 'en'], ['admin_load'], ['admin_nodes', 'admin_machines', 'admin_load']];
        yield 'page of the section' => ['admin_nodes', [], ['admin_nodes'], ['admin_nodes', 'admin_machines', 'admin_load']];
        yield 'record of a tab' => ['admin_machine', ['id' => '1'], ['admin_machines'], []];
        yield 'item of an absent section' => ['admin_bans', [], ['admin_bans'], []];
    }

    /**
     * @param array<string, string> $parameters
     * @param list<string>          $active
     * @param list<string>          $tabs
     */
    #[Group('ACMS-CORE-1378')]
    #[Group('ACMS-UI-0260')]
    #[DataProvider('sections')]
    public function testItemOfSectionIsTabOfItsItem(string $route, array $parameters, array $active, array $tabs): void
    {
        $menu = new class implements Menu {
            public function items(Area $area): array
            {
                return Area::Admin === $area ? [
                    new MenuItem('admin_machines', t('machines'), 300, ['admin_machine'], section: AdminSection::Nodes),
                    new MenuItem('admin_nodes', t('nodes'), 400, count: 1),
                    new MenuItem('admin_load', t('load'), 420, count: 2, section: AdminSection::Nodes),
                    new MenuItem('admin_bans', t('bans'), 520, section: AdminSection::Security),
                ] : [];
            }
        };
        $requests = new RequestStack();
        $requests->push(new Request(attributes: ['_route' => $route, '_route_params' => $parameters]));
        $menus = self::menus($menu, $requests);
        $routes = static fn (array $entries): array => array_map(static fn (array $entry): string => $entry['item']->route, $entries);

        self::assertSame([['admin_nodes', 3], ['admin_bans', null]], array_map(
            static fn (array $entry): array => [$entry['item']->route, $entry['count']],
            $menus->entries(Area::Admin),
        ));
        self::assertSame($active, $routes(array_values(array_filter($menus->pages(Area::Admin), static fn (array $page): bool => $page['active']))));
        self::assertSame($tabs, $routes($menus->section()['tabs'] ?? []));
    }

    #[Group('ACMS-UI-0308')]
    #[Group('ACMS-CORE-1406')]
    public function testChosenIconIsDrawnInTheMenuAndTheWholeListHoldsTheItemsTheReaderDoesNotSee(): void
    {
        $menu = new class implements Menu, MenuCatalog {
            public function items(Area $area): array
            {
                return Area::Cabinet === $area ? [new MenuItem('cabinet_sites', t('sites'), 100, icon: 'globe', bar: true)] : [];
            }

            public function catalog(Area $area): array
            {
                return Area::Cabinet === $area ? [new MenuItem('cabinet_dbs', t('dbs'), 50, icon: 'database'), ...$this->items($area)] : [];
            }
        };
        $icon = Menus::icon($menu->items(Area::Cabinet)[0]);
        self::service(Settings::class)->save($icon, MenuIcon::Star->value);
        $menus = self::menus($menu, new RequestStack(), $menu);
        $icons = static fn (array $entries): array => array_map(static fn (array $entry): array => [$entry['item']->route, $entry['item']->icon], $entries);

        self::assertSame([['cabinet_sites', 'star']], $icons($menus->entries(Area::Cabinet)));
        self::assertSame([['cabinet_sites', 'star']], $icons($menus->bar(Area::Cabinet->value)));
        self::assertSame([['cabinet_dbs', 'database'], ['cabinet_sites', 'globe']], $icons($menus->whole(Area::Cabinet)[0]['items']));
    }

    private static function menus(Menu $menu, RequestStack $requests, MenuCatalog ...$catalogs): Menus
    {
        return new Menus([$menu], $catalogs, $requests, self::service(Settings::class));
    }
}
