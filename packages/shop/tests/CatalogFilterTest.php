<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Core\Ui\Table;
use AdzerCMS\Shop\Catalog\CatalogFilter;
use AdzerCMS\Shop\Catalog\CatalogOrder;
use AdzerCMS\Shop\Controller\StorefrontController;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Tests\Fixture\PriceLimit;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class CatalogFilterTest extends ShopTestCase
{
    private const SHOP = '/shop';
    private const LIMIT = '?limit%5Bupto%5D=';

    private Category $mugs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mugs = $this->category('Кружки');
        $this->filter(PriceLimit::FIRST)->ready = true;
    }

    #[Group('ACMS-SHOP-0045')]
    #[Group('ACMS-SHOP-0080')]
    #[Group('ACMS-SHOP-0081')]
    #[Group('ACMS-SHOP-0107')]
    public function testModuleNarrowsCatalogByParameterItsLinksKeep(): void
    {
        $steel = $this->category('Стальные', 2, $this->mugs);
        $glass = $this->category('Стеклянные', 3, $this->mugs);
        foreach (range(1, StorefrontController::SIZE + 1) as $number) {
            $this->product($steel, 'Кружка '.$number, null, ['S' => '500', 'L' => '900'], position: $number);
        }
        $this->product($glass, 'Бокал', '501');
        $this->filter(PriceLimit::FIRST)->closed = [(int) $glass->getId()];
        $address = self::SHOP.'/category/'.$this->mugs->getId();

        $page = $this->arrive($address.'?limit[upto]=500&limit[sort]=&limit[alien]=1&unknown=2');

        self::assertCount(StorefrontController::SIZE, $page->filter('.offer-title'));
        self::assertStringContainsString(self::phrase('shop.filter.found', ['count' => StorefrontController::SIZE + 1]), $page->filter('main')->text());
        self::assertSame('500', $page->filter('form input[name="limit[upto]"]')->attr('value'));
        self::assertSame($address, parse_url((string) $page->filter('link[rel="canonical"]')->attr('href'), \PHP_URL_PATH));
        self::assertNull(parse_url((string) $page->filter('link[rel="canonical"]')->attr('href'), \PHP_URL_QUERY));
        self::assertSame(
            [
                ['Стальные', self::SHOP.'/category/'.$steel->getId().self::LIMIT.'500'],
                ['Стеклянные', self::SHOP.'/category/'.$glass->getId()],
                ['Up to 500 ×', $address],
                [self::phrase('shop.filter.reset'), $address],
            ],
            $page->filter('nav.tabs a')->each(static fn (Crawler $link): array => [$link->text(), $link->attr('href')]),
        );

        $next = (string) $page->filter('.pager a')->last()->attr('href');
        self::assertSame(['Кружка '.(StorefrontController::SIZE + 1)], self::names($this->arrive($next)));
    }

    #[Group('ACMS-SHOP-0161')]
    public function testOnlyAnswerForTheListChangesTheAddress(): void
    {
        $this->product($this->mugs, 'Кружка', '300');
        $address = self::SHOP.'?limit[upto]=500&limit[sort]=';

        $this->client->request('GET', $address, server: ['HTTP_HX_REQUEST' => 'true', 'HTTP_HX_TARGET' => Table::ROWS]);
        self::assertResponseHeaderSame('HX-Push-Url', self::SHOP.self::LIMIT.'500');

        $this->client->request('GET', $address, server: ['HTTP_HX_REQUEST' => 'true', 'HTTP_HX_TARGET' => 'found']);
        self::assertResponseNotHasHeader('HX-Push-Url');
    }

    #[Group('ACMS-SHOP-0160')]
    public function testFieldOfTheOrderComesBeforeTheFieldsOfAllModules(): void
    {
        $this->product($this->mugs, 'Кружка', '300');
        $other = $this->filter(PriceLimit::SECOND);
        $other->ready = true;
        $other->order = '@Theme/_filter_field.html.twig';

        self::assertSame(
            ['other[upto]', 'limit[upto]', 'other[upto]'],
            $this->arrive(self::SHOP)->filter('form.table-filters input')->each(static fn (Crawler $field): ?string => $field->attr('name')),
        );
    }

    #[Group('ACMS-SHOP-0107')]
    public function testEmptyOutcomeNamesModuleTitleAndOffersReset(): void
    {
        $this->product($this->mugs, 'Кружка', '300');
        $this->filter(PriceLimit::FIRST)->title = 'До сотни';

        $page = $this->arrive(self::SHOP.self::LIMIT.'100');

        self::assertSame('До сотни', $page->filter('h1')->text());
        self::assertSame(self::phrase('shop.storefront.nothing'), $page->filter('.empty-state')->text());
        self::assertSame(self::SHOP, $page->filter('nav.tabs a')->last()->attr('href'));
    }

    #[Group('ACMS-SHOP-0080')]
    #[Group('ACMS-SHOP-0085')]
    #[Group('ACMS-SHOP-0106')]
    public function testLowestModuleOrdersCatalogBeforeItsOwnOrder(): void
    {
        $plates = $this->category('Тарелки', 2);
        $this->product($this->mugs, 'Кружка', '700');
        $this->product($this->mugs, 'Термокружка', null, ['S' => '900', 'L' => '200'], position: 2);
        $this->product($plates, 'Тарелка', null, ['S' => '500', 'M' => '550', 'L' => '600']);
        $this->filter(PriceLimit::SECOND)->ready = true;

        self::assertSame(['Кружка', 'Термокружка', 'Тарелка'], self::names($this->arrive(self::SHOP)));

        $page = $this->arrive(self::SHOP.'?other[sort]=varied');
        self::assertSame(['Тарелка', 'Термокружка', 'Кружка'], self::names($page));
        self::assertCount(0, $page->filter('h2'), 'the categories do not part the products a module orders');

        self::assertSame(['Тарелка', 'Термокружка'], self::names($this->arrive(self::SHOP.'?other[sort]=varied&other[upto]=600&limit[sort]=cheap&limit[upto]=1000')));
    }

    #[Group('ACMS-SHOP-0286')]
    public function testSeniorDefaultOrderActsUntilFilterOrdersCatalog(): void
    {
        $this->product($this->mugs, 'Кружка', '700');
        $this->product($this->mugs, 'Термокружка', '200', position: 2);
        $this->product($this->category('Тарелки', 2), 'Тарелка', '500');
        $price = CatalogFilter::PRODUCT.'.lowest';
        $this->filter(PriceLimit::FIRST)->default = new CatalogOrder($price, \SortDirection::Descending);
        $this->filter(PriceLimit::SECOND)->default = new CatalogOrder($price);
        $this->filter(PriceLimit::SECOND)->ready = true;

        $page = $this->arrive(self::SHOP);
        self::assertSame(['Кружка', 'Тарелка', 'Термокружка'], self::names($page));
        self::assertCount(0, $page->filter('h2'), 'the categories do not part the products of the default order');

        self::assertSame(['Термокружка', 'Тарелка', 'Кружка'], self::names($this->arrive(self::SHOP.'?limit[upto]=900')), 'the module that keeps silent leaves the order to the next one');
        self::assertSame(['Термокружка', 'Тарелка', 'Кружка'], self::names($this->arrive(self::SHOP.'?other[sort]=cheap')), 'the order of a filter goes before the default one');
    }

    /** @return list<string> */
    private static function names(Crawler $page): array
    {
        return $page->filter('.offer-title')->each(static fn (Crawler $title): string => $title->text());
    }

    private function filter(string $key): PriceLimit
    {
        $filter = self::getContainer()->get($key);
        self::assertInstanceOf(PriceLimit::class, $filter);

        return $filter;
    }
}
