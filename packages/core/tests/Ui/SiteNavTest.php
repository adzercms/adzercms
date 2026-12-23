<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui;

use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\SiteLink;
use AdzerCMS\Contracts\Ui\SiteMenu;
use AdzerCMS\Contracts\Ui\SiteSections;
use AdzerCMS\Core\Ui\SiteNav;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\IdentityTranslator;

use function Symfony\Component\Translation\t;

final class SiteNavTest extends TestCase
{
    /** @return iterable<string, array{list<SiteMenu>, list<string>}> */
    public static function menus(): iterable
    {
        yield 'sections by weight without a menu service' => [[], ['Shop /shop', 'Help /help current']];
        yield 'the menu service builds the items from the sections by route' => [[new class implements SiteMenu {
            public function arrange(array $sections): array
            {
                return [new SiteLink('Home', '/'), $sections['help']];
            }
        }], ['Home /', 'Help /help current']];
    }

    /**
     * @param list<SiteMenu> $menus
     * @param list<string>   $shown
     */
    #[Group('ACMS-UI-0168')]
    #[DataProvider('menus')]
    public function testSiteMenuTakesSectionsOfModules(array $menus, array $shown): void
    {
        $sections = new class implements SiteSections {
            public function sections(): array
            {
                return [new MenuItem('help', t('Help'), 200, ['help_article']), new MenuItem('shop', t('Shop'), 100)];
            }
        };
        $routes = new RouteCollection();
        $routes->add('help', new Route('/help'));
        $routes->add('shop', new Route('/shop'));
        $requests = new RequestStack();
        $requests->push(new Request(attributes: ['_route' => 'help_article']));

        $nav = new SiteNav([$sections], $menus, new UrlGenerator($routes, new RequestContext()), $requests, new IdentityTranslator());

        self::assertSame($shown, array_map(self::shown(...), $nav->items()));
    }

    /** @return iterable<string, array{string, string, array<string, string>, list<string>}> */
    public static function pages(): iterable
    {
        yield 'the page of the anchors' => ['/', 'home', [], ['Prices #prices', 'Formats #formats', 'Tyres /c/tyres', 'Wheels /c/wheels']];
        yield 'the page of a section' => ['/c/wheels', 'category', ['slug' => 'wheels'], ['Prices /#prices', 'Formats /#formats', 'Tyres /c/tyres', 'Wheels /c/wheels current']];
        yield 'a page the section leads' => ['/c/wheels/7', 'product', ['slug' => 'wheels', 'id' => '7'], ['Prices /#prices', 'Formats /#formats', 'Tyres /c/tyres', 'Wheels /c/wheels current']];
    }

    /**
     * @param array<string, string> $parameters
     * @param list<string>          $shown
     */
    #[Group('ACMS-UI-0167')]
    #[DataProvider('pages')]
    public function testSectionsOfOneRouteDifferByParametersAndAnchor(string $path, string $route, array $parameters, array $shown): void
    {
        $sections = new class implements SiteSections {
            public function sections(): array
            {
                return [
                    new MenuItem('home', t('Prices'), 100, fragment: 'prices'),
                    new MenuItem('home', t('Formats'), 110, fragment: 'formats'),
                    new MenuItem('category', t('Tyres'), 120, ['product'], parameters: ['slug' => 'tyres']),
                    new MenuItem('category', t('Wheels'), 130, ['product'], parameters: ['slug' => 'wheels']),
                ];
            }
        };
        $routes = new RouteCollection();
        $routes->add('home', new Route('/'));
        $routes->add('category', new Route('/c/{slug}'));
        $request = Request::create($path);
        $request->attributes->add(['_route' => $route, '_route_params' => $parameters]);
        $requests = new RequestStack();
        $requests->push($request);

        $links = (new SiteNav([$sections], [], new UrlGenerator($routes, new RequestContext()), $requests, new IdentityTranslator()))->sections();

        self::assertSame(['home#prices', 'home#formats', 'category?slug=tyres', 'category?slug=wheels'], array_keys($links));
        self::assertSame($shown, array_values(array_map(self::shown(...), $links)));
    }

    private static function shown(SiteLink $link): string
    {
        return $link->label.' '.$link->url.($link->current ? ' current' : '');
    }
}
