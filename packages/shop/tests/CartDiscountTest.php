<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Cart;
use AdzerCMS\Shop\CartLine;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderItem;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\PickupPoint;
use AdzerCMS\Shop\Sale\Prices;
use AdzerCMS\Shop\Sale\Terms;
use AdzerCMS\Shop\ShopSettings;
use AdzerCMS\Shop\Tests\Fixture\Counters;
use AdzerCMS\Shop\Tests\Fixture\Ration;
use AdzerCMS\Shop\Tests\Stand\Bulk;
use AdzerCMS\Shop\Tests\Stand\Markdown;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\StaticMessage;

final class CartDiscountTest extends ShopTestCase
{
    use Configuration;

    private const CART = '/shop/cart';
    private const FORM = 'form[action="/shop/order"]';
    private const BUYER = ['name' => 'Анна', 'phone' => '89991234567'];

    private Product $mug;
    private Product $plate;

    protected function setUp(): void
    {
        parent::setUp();
        $goods = $this->category('Товары');
        $this->mug = $this->product($goods, 'Кружка', '300');
        $this->plate = $this->product($goods, 'Тарелка', '1000', position: 2);
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1']);
        self::service(Counters::class)->points = [new PickupPoint('center', 'Ленина, 1')];
        $this->client->setServerParameter('REMOTE_ADDR', '192.0.2.'.random_int(1, 254));
    }

    #[Group('ACMS-SHOP-0244')]
    #[Group('ACMS-SHOP-0016')]
    #[Group('ACMS-US-0101')]
    public function testDiscountOfTheWholeCartGoesOverTheOneOfTheProductToTheOrder(): void
    {
        self::service(Markdown::class, Markdown::FIRST)->price = fn ($tag): ?string => $this->mug->getId() === $tag->product ? '240' : null;
        self::service(Prices::class)->recount();
        $bulk = self::bulk(Bulk::FIRST);
        $bulk->from = 3;
        $this->add($this->mug, 2);
        self::assertSame([[self::phrase('shop.cart.goods', ['count' => 2]), self::sum('600')], [self::phrase('shop.cart.discount'), self::sum('-120')], [self::phrase('shop.cart.total'), self::sum('480')]], $this->totals());

        $this->add($this->plate);
        $bulk->asked = [];
        self::assertStringContainsString('(3)', $this->arrive('/shop')->filter('.site-nav')->text());
        self::assertSame([], $bulk->asked, 'the count of the cart asks for no discount');

        $page = $this->arrive(self::CART);
        self::assertSame([[2, 1]], array_values(array_unique($bulk->asked, \SORT_REGULAR)), 'a module sees all the positions of the cart with their quantities at once');
        self::assertSame(
            [[self::sum('216'), self::sum('300'), Bulk::condition(10, 3), self::sum('432')], [self::sum('900'), self::sum('1000'), Bulk::condition(10, 3), self::sum('900')]],
            $page->filter('tbody tr')->each(static fn (Crawler $row): array => [
                ...$row->filter('td')->eq(1)->filter('.promo-now, .promo-was, .muted')->each(static fn (Crawler $part): string => $part->text()),
                $row->filter('td')->eq(3)->text(),
            ]),
        );
        self::assertSame([self::sum('1600'), self::sum('-268'), self::sum('1332')], array_column($this->totals(), 1));

        $select = fn (string $selected): Crawler => $this->post('/shop/cart/line', ['line' => (string) $this->plate->getId(), 'quantity' => '1', 'selected' => $selected]);
        $select('0');
        self::assertSame([self::sum('600'), self::sum('-120'), self::sum('480')], array_column($this->totals(), 1), 'a line left out of the order counts for no discount');
        $select('1');

        $this->submitWith($page->filter(self::FORM)->form(), self::BUYER);
        $order = $this->taken();
        self::assertSame(['1332.00', [[2, '216.00'], [1, '900.00']]], [$order->getTotal(), array_map(static fn (OrderItem $item): array => [$item->getQuantity(), $item->getPrice()], $order->getItems())]);
    }

    #[Group('ACMS-SHOP-0244')]
    public function testLeastPriceOfSeveralModulesCountsOnlyWhatIsSold(): void
    {
        self::bulk(Bulk::FIRST)->from = 2;
        $second = self::bulk(Bulk::SECOND);
        [$second->from, $second->percent] = [3, 20];
        $this->add($this->mug, 2);
        $this->add($this->plate);
        self::assertSame([Bulk::condition(20, 3), Bulk::condition(20, 3)], $this->conditions());

        self::service(Ration::class, Ration::SENIOR)->terms = ['Тарелка' => new Terms(refusal: new Refusal(new StaticMessage('Sold out')))];
        self::assertSame([Bulk::condition(10, 2)], $this->conditions());

        $line = self::service(Cart::class)->pick((int) $this->mug->getId(), null, '3');
        self::assertInstanceOf(CartLine::class, $line);
        self::assertSame(['720.00', '900.00'], [$line->sum(), $line->was()]);
    }

    #[Group('ACMS-SHOP-0245')]
    #[Group('ACMS-US-0101')]
    public function testOrderDearerThanShownIsTakenOnlyWithTheNewTotal(): void
    {
        $bulk = self::bulk(Bulk::FIRST);
        $bulk->from = 2;
        $this->add($this->mug, 2);
        $form = $this->arrive(self::CART)->filter(self::FORM)->form();

        $bulk->from = null;
        $page = $this->submitWith($form, self::BUYER);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(self::phrase('shop.refusal.total', ['total' => Money::precise('600')]), $page->filter('.flash-error')->text());
        self::assertSame(0, $this->em->getRepository(Order::class)->count());

        self::assertSame(self::BUYER['name'], $page->filter('[name="name"]')->attr('value'));
        $bulk->from = 2;
        $this->client->submit($page->filter(self::FORM)->form());
        self::assertSame('540.00', $this->taken()->getTotal(), 'a cheaper order is taken at once');
    }

    private function add(Product $product, int $quantity = 1): void
    {
        $this->post(self::CART, ['product' => (string) $product->getId(), 'quantity' => (string) $quantity]);
        $this->client->followRedirect();
    }

    /** @return list<array{string, string}> */
    private function totals(): array
    {
        return $this->arrive(self::CART)->filter('tfoot tr')->each(static fn (Crawler $row): array => [$row->filter('th')->first()->text(), $row->filter('th')->eq(1)->text()]);
    }

    /** @return list<string> */
    private function conditions(): array
    {
        return $this->arrive(self::CART)->filter('tbody td:nth-child(2) .muted')->each(static fn (Crawler $condition): string => $condition->text());
    }

    private function taken(): Order
    {
        return $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
    }

    /** @param Bulk::FIRST|Bulk::SECOND $id */
    private static function bulk(string $id): Bulk
    {
        return self::service(Bulk::class, $id);
    }

    private static function sum(string $amount): string
    {
        return self::phrase(Money::precise($amount));
    }
}
