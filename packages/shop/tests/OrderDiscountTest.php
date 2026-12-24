<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Balance\Tests\Balances;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderItem;
use AdzerCMS\Shop\PickupPoint;
use AdzerCMS\Shop\ShopSettings;
use AdzerCMS\Shop\Tests\Fixture\Counters;
use AdzerCMS\Shop\Tests\Fixture\Coupon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\StaticMessage;

final class OrderDiscountTest extends ShopTestCase
{
    use Balances;
    use Configuration;

    private const CART = '/shop/cart';
    private const FORM = 'form[action="/shop/order"]';
    private const LATE = 'The coupon has just been used';

    protected function setUp(): void
    {
        parent::setUp();
        $goods = $this->category('Товары');
        $mug = $this->product($goods, 'Кружка', '300');
        $plate = $this->product($goods, 'Тарелка', '1000', position: 2);
        $this->configure([ShopSettings::DELIVERY => '1', ShopSettings::DELIVERY_PRICE => '200', ShopSettings::BALANCE => '1', ShopSettings::ON_RECEIPT => '1']);
        self::service(Counters::class)->points = [new PickupPoint('center', 'Ленина, 1')];
        $this->client->setServerParameter('REMOTE_ADDR', '192.0.2.'.random_int(1, 254));
        foreach ([[$mug, '2'], [$plate, '1']] as [$product, $quantity]) {
            $this->post(self::CART, ['product' => (string) $product->getId(), 'quantity' => $quantity]);
        }
        self::coupon(Coupon::SENIOR)->percent = 50;
    }

    #[Group('ACMS-SHOP-0260')]
    #[Group('ACMS-SHOP-0261')]
    public function testDiscountOfTheOrderLowersWhatIsPaidAndNotTheCart(): void
    {
        self::coupon(Coupon::JUNIOR)->percent = 10;
        $buyer = $this->record('79990000021');
        $this->fund($buyer, '920');
        $this->client->loginUser($buyer);

        $page = $this->order($this->arrive(self::CART), Coupon::CODE, '');
        self::assertSame([self::sum('1600'), self::sum('200'), self::sum('1800')], $page->filter('tfoot th:nth-child(2)')->each(static fn (Crawler $sum): string => $sum->text()));
        self::assertSame('1600.00', $page->filter('[name="total"]')->attr('value'));

        $this->order($page, Coupon::CODE);
        $order = $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
        self::assertSame(
            ['920.00', [[2, '135.00'], [1, '450.00']], '0.00'],
            [$order->getTotal(), array_map(static fn (OrderItem $item): array => [$item->getQuantity(), $item->getPrice()], $order->getItems()), $this->account($buyer)->getBalance()],
        );
        self::assertSame([['920.00'], ['920.00']], [self::coupon(Coupon::SENIOR)->taken, self::coupon(Coupon::JUNIOR)->taken]);
    }

    #[Group('ACMS-SHOP-0260')]
    #[TestWith([Coupon::UNKNOWN, 'WINTER'])]
    #[TestWith([self::LATE, Coupon::CODE])]
    public function testRefusedDiscountOpensTheFormAgainWithoutTheOrder(string $reason, string $code): void
    {
        self::coupon(Coupon::SENIOR)->late = new Refusal(new StaticMessage(self::LATE));
        $buyer = $this->record('79990000021');
        $this->fund($buyer, '2000');
        $this->client->loginUser($buyer);

        $page = $this->order($this->arrive(self::CART), $code);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$reason, $code], [$page->filter('.flash-error')->text(), $page->filter('[name="coupon[code]"]')->attr('value')]);
        self::assertSame([0, '2000.00'], [$this->em->getRepository(Order::class)->count(), $this->account($buyer)->getBalance()]);
    }

    private function order(Crawler $page, string $code, string $address = 'Мира, 5'): Crawler
    {
        return $this->submitWith($page->filter(self::FORM)->form(), [
            'name' => 'Анна',
            'phone' => '89991234567',
            'address' => $address,
            'payment' => 'balance',
            Coupon::KEY => ['code' => $code],
        ]);
    }

    /** @param Coupon::SENIOR|Coupon::JUNIOR $id */
    private static function coupon(string $id): Coupon
    {
        return self::service(Coupon::class, $id);
    }

    private static function sum(string $amount): string
    {
        return self::phrase(Money::precise($amount));
    }
}
