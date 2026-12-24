<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\Tests\Fixture\PriceLimit;
use AdzerCMS\Shop\Tests\Stand\Bulk;
use AdzerCMS\Shop\Tests\Stand\Dollars;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class ShownPricesTest extends ShopTestCase
{
    private Product $mug;
    private Product $plate;

    protected function setUp(): void
    {
        parent::setUp();
        $goods = $this->category('Товары');
        $this->mug = $this->product($goods, 'Кружка', null, ['S' => '900', 'L' => '200']);
        $this->product($goods, 'Термокружка', null, ['S' => '500', 'L' => '700'], position: 2);
        $this->plate = $this->product($goods, 'Тарелка', '100', position: 3);
        self::service(Dollars::class)->open = true;
    }

    #[Group('ACMS-SHOP-0290')]
    #[Group('ACMS-US-0108')]
    public function testCatalogIsShownNarrowedAndOrderedByThePricesOfTheModule(): void
    {
        self::service(PriceLimit::class, PriceLimit::FIRST)->ready = true;

        $page = $this->arrive('/shop');
        self::assertSame([self::sum('90'), self::sum('50'), ''], $page->filter('.offer-price')->each(static fn (Crawler $price): string => $price->text()));
        self::assertSame(self::phrase('shop.refusal.unlisted'), $page->filter('#product-'.$this->plate->getId().' .offer-actions')->text());

        self::assertSame(['Термокружка', 'Кружка'], self::names($this->arrive('/shop?limit[upto]=90&limit[sort]=cheap')));
        self::assertSame(['Термокружка'], self::names($this->arrive('/shop?limit[upto]=60&limit[sort]=cheap')));

        self::assertSame([['90.00', Dollars::CURRENCY, 'InStock'], ['20.00', Dollars::CURRENCY, 'InStock']], $this->offered($this->mug));
        self::assertSame([[null, null, 'OutOfStock']], $this->offered($this->plate));
    }

    #[Group('ACMS-SHOP-0290')]
    #[Group('ACMS-SHOP-0244')]
    #[Group('ACMS-US-0108')]
    public function testCartCountsThePricesOfTheModuleAndTakesNothingWithoutAPrice(): void
    {
        self::service(Bulk::class, Bulk::FIRST)->from = 1;

        $this->post('/shop/cart', ['product' => (string) $this->plate->getId()]);
        self::assertSame(self::phrase('shop.refusal.unlisted'), self::toast($this->client->followRedirect(), 'error'));
        $this->post('/shop/cart', ['product' => (string) $this->mug->getId(), 'variant' => (string) $this->mug->getVariants()[0]->getId(), 'quantity' => '2']);

        $cart = $this->arrive('/shop/cart');
        $row = $cart->filter('tbody tr td');
        self::assertCount(1, $cart->filter('tbody tr'));
        self::assertSame(
            [self::sum('81'), self::sum('90'), self::sum('162'), self::sum('162')],
            [$row->eq(1)->filter('.promo-now')->text(), $row->eq(1)->filter('.promo-was')->text(), $row->eq(3)->text(), $cart->filter('tfoot tr')->last()->filter('th')->eq(1)->text()],
        );
    }

    /** @return list<array{?string, ?string, string}> */
    private function offered(Product $product): array
    {
        $offers = json_decode($this->arrive('/shop/'.$product->getId())->filter('script[type="application/ld+json"]')->text(), true, flags: \JSON_THROW_ON_ERROR)['@graph'][0]['offers'];

        return array_map(
            static fn (array $offer): array => [$offer['price'] ?? null, $offer['priceCurrency'] ?? null, basename($offer['availability'])],
            array_is_list($offers) ? $offers : [$offers],
        );
    }

    /** @return list<string> */
    private static function names(Crawler $page): array
    {
        return $page->filter('.offer-title')->each(static fn (Crawler $title): string => $title->text());
    }

    private static function sum(string $amount): string
    {
        return self::phrase(Money::precise($amount, Dollars::CURRENCY));
    }
}
