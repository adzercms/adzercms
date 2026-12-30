<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\Payment\OnReceiptWay;
use AdzerCMS\Shop\Receipt;
use AdzerCMS\Shop\Returned;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class SalesTest extends ShopTestCase
{
    private const string DASHBOARD = '/admin';
    private const string SALES = '/admin?tab=sales';
    private const string PURCHASE = '019b5000-0000-7000-8000-000000000001';

    private Category $shelf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInOwner();
        $this->shelf = $this->category('Посуда');
    }

    #[Group('ACMS-SHOP-0312')]
    #[Group('ACMS-SHOP-0313')]
    #[Group('ACMS-SHOP-0314')]
    #[Group('ACMS-US-0110')]
    public function testRevenueGoesToTheDayOfPaymentOrHandover(): void
    {
        $mug = $this->product($this->shelf, 'Кружка');
        self::mockTime('2026-09-30 23:59');
        $this->sell($mug);
        self::mockTime('2026-10-20 10:00');
        $this->sell($mug);
        $received = $this->sell($mug, paid: false);
        $cancelled = $this->sell($mug);
        $this->sell($mug, paid: false);

        self::mockTime('2026-10-22 00:00');
        $this->reread($received)->stage(OrderStatus::Done);
        $this->reread($cancelled)->cancel(false);
        $this->em->flush();

        $page = $this->arrive(self::DASHBOARD);
        self::assertSame(
            [self::sum('900'), self::sum('1800')],
            array_map(static fn (string $label): string => self::tile($page, self::phrase($label)), ['shop.sales.today', 'shop.sales.month']),
        );
        self::assertSame(
            [self::SALES, self::SALES],
            $page->filter('a.stat-card')->each(static fn (Crawler $tile): ?string => $tile->attr('href')),
        );

        $sales = $this->fragment(self::SALES);
        self::assertSame(self::sum('1800'), self::tile($sales, self::phrase('shop.sales.revenue')));
        self::assertSame([...array_fill(0, 19, '0'), '900', '0', '900'], self::values($sales));

        $first = $this->fragment(self::SALES.'&scale=month&year=2026&month=9');
        self::assertSame(['900'], self::values($first), 'the chart starts with the first sale of the shop');
        self::assertCount(1, $first->filter('.chart-line .chart-point'), 'the only day of the chart is a visible mark');
        self::assertCount(0, $this->fragment(self::SALES.'&scale=month&year=2026&month=8')->filter('.chart, tbody'));
    }

    #[Group('ACMS-SHOP-0313')]
    #[Group('ACMS-SHOP-0314')]
    #[Group('ACMS-US-0110')]
    public function testProductsGoByRevenueWithoutDeliveryAndReturnedPieces(): void
    {
        $mug = $this->product($this->shelf, 'Кружка');
        $plate = $this->product($this->shelf, 'Тарелка');
        $spoon = $this->product($this->shelf, 'Ложка');
        $this->sell($mug, 2);
        $this->sell($plate, 5);
        $this->sell($spoon, 4);
        $order = new Order('Анна', '79991234567', null, Receipt::Delivery, null, null, 'Ленина, 1', null, OnReceiptWay::KEY, '300.00', '900.00');
        $order->hold($mug, 'Кружка', null, '100.00', 6, purchaseId: self::PURCHASE);
        $order->settle();
        $order->giveBack([self::PURCHASE => new Returned(2, 0)]);
        $this->em->persist($order);
        $this->em->remove($this->reread($plate));
        $this->em->flush();

        $sales = $this->fragment(self::SALES);

        self::assertSame([
            ['Кружка', '6', self::sum('600'), '/admin/shop/products/'.$mug->getId()],
            ['Тарелка', '5', self::sum('500'), null],
            ['Ложка', '4', self::sum('400'), '/admin/shop/products/'.$spoon->getId()],
        ], $sales->filter('tbody tr')->each(static fn (Crawler $row): array => [...$row->filter('td')->each(static fn (Crawler $cell): string => trim($cell->text())), $row->attr('data-href')]));
        self::assertSame(self::sum('3400'), self::tile($sales, self::phrase('shop.sales.revenue')), 'the total of the orders without the returned pieces');
        self::assertSame(['Тарелка'], self::firstCells($this->fragment(self::SALES.'&q='.rawurlencode('тарел'))));
    }

    #[Group('ACMS-SHOP-0288')]
    #[Group('ACMS-SHOP-0328')]
    #[Group('ACMS-US-0108')]
    #[Group('ACMS-US-0110')]
    public function testSalesInSeveralCurrenciesAreNeverAddedTogether(): void
    {
        $this->sell($this->product($this->shelf, 'Кружка'));
        self::assertCount(0, $this->fragment(self::SALES)->filter('select[name="currency"]'), 'one currency leaves nothing to choose');
        $order = new Order('Anna', '79991234567', null, Receipt::Delivery, null, null, 'Main st, 1', null, OnReceiptWay::KEY, null, '90.00', currency: 'USD');
        $order->hold($this->product($this->shelf, 'Тарелка'), 'Тарелка', null, '45.00', 2);
        $order->settle();
        $this->em->persist($order);
        $this->em->flush();

        $tile = $this->arrive(self::DASHBOARD)->filter('a.stat-card')->first();
        self::assertSame(
            [[self::sum('900'), self::sum('90', 'USD')], self::phrase('shop.sales.orders', ['count' => 2])],
            [$tile->filter('.stat-value')->each(static fn (Crawler $sum): string => $sum->text()), $tile->filter('.stat-sub')->text()],
        );

        $shown = [];
        foreach ([self::SALES, self::SALES.'&currency=USD'] as $address) {
            $sales = $this->fragment($address);
            $shown[] = [$sales->filter('select[name="currency"] option[selected]')->text(), self::tile($sales, self::phrase('shop.sales.revenue')), $sales->filter('.chart-unit')->text(), self::firstCells($sales), $sales->filter('tbody td')->eq(2)->text()];
        }
        self::assertSame([
            ['RUB', self::sum('900'), '₽', ['Кружка'], self::sum('100')],
            ['USD', self::sum('90', 'USD'), '$', ['Тарелка'], self::sum('90', 'USD')],
        ], $shown);
    }

    /** @return list<string> */
    private static function values(Crawler $sales): array
    {
        return explode(',', (string) $sales->filter('.chart-line')->attr('data-values'));
    }

    private static function sum(string $amount, string $currency = Money::CURRENCY): string
    {
        return self::phrase(Money::precise($amount, $currency));
    }
}
