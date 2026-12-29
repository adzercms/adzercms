<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui;

use AdzerCMS\Contracts\Ui\AdminSection;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Core\Module\Bundles;
use AdzerCMS\Core\Ui\Menus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

use function Symfony\Component\Translation\t;

final class MenusTest extends TestCase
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

        $items = array_merge(...array_column((new Menus([$menu], $requests, new Bundles([])))->of(Area::Admin->value), 'items'));

        self::assertSame($active, array_values(array_map(
            static fn (array $entry): string => $entry['item']->route,
            array_filter($items, static fn (array $entry): bool => $entry['active']),
        )));
    }

    #[Group('ACMS-UI-0253')]
    #[Group('ACMS-UI-0254')]
    #[Group('ACMS-CORE-1103')]
    public function testItemsGoToTheGroupOfTheirAreaUnderTheGroupsOfServices(): void
    {
        $menu = new class implements Menu {
            public function items(Area $area): array
            {
                return Area::Admin === $area ? [
                    new MenuItem('admin_nodes', t('nodes'), 500, count: 2),
                    new MenuItem('admin_dashboard', t('dashboard'), 0),
                    new MenuItem('admin_domains', t('domains'), 220, count: 1),
                ] : [
                    new MenuItem('cabinet_account', t('home'), 0),
                    new MenuItem('cabinet_sites', t('sites'), 35, group: t('hosting'), count: 1),
                    new MenuItem('cabinet_backups', t('backups'), 70, group: t('hosting')),
                    new MenuItem('cabinet_mirrors', t('mirrors'), 80, group: t('mirror')),
                ];
            }
        };
        $requests = new RequestStack();
        $requests->push(new Request(attributes: ['_route' => 'cabinet_sites'], cookies: [Menus::COOKIE => 'mirror|core.menu.admin']));
        $menus = new Menus([$menu], $requests, new Bundles([]));
        $groups = static fn (Area $area): array => array_map(
            static fn (array $group): array => [$group['key'], $group['open'], $group['count'], array_map(static fn (array $entry): string => $entry['item']->route, $group['items'])],
            $menus->of($area->value),
        );

        self::assertSame([['core.menu.admin', true, 3, ['admin_dashboard', 'admin_domains', 'admin_nodes']]], $groups(Area::Admin));
        self::assertSame([
            ['hosting', true, 1, ['cabinet_sites', 'cabinet_backups']],
            ['mirror', true, 0, ['cabinet_mirrors']],
            ['core.menu.record', false, 0, ['cabinet_account']],
        ], $groups(Area::Cabinet));
    }

    /** @return iterable<string, array{string, array<string, string>, list<string>, list<string>}> */
    public static function sections(): iterable
    {
        yield 'page of a tab' => ['admin_transfers', ['_locale' => 'en'], ['admin_transfers'], ['admin_finance', 'admin_invoices', 'admin_transfers']];
        yield 'page of the section' => ['admin_finance', [], ['admin_finance'], ['admin_finance', 'admin_invoices', 'admin_transfers']];
        yield 'record of a tab' => ['admin_invoice', ['id' => '1'], ['admin_invoices'], []];
        yield 'item of an absent section' => ['admin_load', [], ['admin_load'], []];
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
                    new MenuItem('admin_invoices', t('invoices'), 300, ['admin_invoice'], section: AdminSection::Finance),
                    new MenuItem('admin_finance', t('finance'), 400, count: 1),
                    new MenuItem('admin_transfers', t('transfers'), 420, count: 2, section: AdminSection::Finance),
                    new MenuItem('admin_load', t('load'), 520, section: AdminSection::Nodes),
                ] : [];
            }
        };
        $requests = new RequestStack();
        $requests->push(new Request(attributes: ['_route' => $route, '_route_params' => $parameters]));
        $menus = new Menus([$menu], $requests, new Bundles([]));
        $routes = static fn (array $entries): array => array_map(static fn (array $entry): string => $entry['item']->route, $entries);

        self::assertSame([['admin_finance', 3], ['admin_load', null]], array_map(
            static fn (array $entry): array => [$entry['item']->route, $entry['count']],
            $menus->entries(Area::Admin),
        ));
        self::assertSame($active, $routes(array_values(array_filter($menus->pages(Area::Admin), static fn (array $page): bool => $page['active']))));
        self::assertSame($tabs, $routes($menus->section()['tabs'] ?? []));
        self::assertSame('admin_load' === $route ? null : 'admin_finance', ($menus->section(true)['item'] ?? null)?->route);
    }
}
