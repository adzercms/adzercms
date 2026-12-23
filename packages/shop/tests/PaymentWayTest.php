<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Repository\NoticeRepository;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Shop\Controller\Admin\OrderController;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\OrderPaid;
use AdzerCMS\Shop\OrderRefused;
use AdzerCMS\Shop\OrderResumed;
use AdzerCMS\Shop\Orders;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\PickupPoint;
use AdzerCMS\Shop\Settlement;
use AdzerCMS\Shop\ShopEvent;
use AdzerCMS\Shop\ShopSettings;
use AdzerCMS\Shop\Tests\Fixture\Counters;
use AdzerCMS\Shop\Tests\Fixture\Voucher;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Translation\StaticMessage;

final class PaymentWayTest extends ShopTestCase
{
    use Configuration;
    use Delivery;

    private const CART = '/shop/cart';
    private const ORDER = '/shop/order';
    private const BUYER = ['name' => 'Анна', 'phone' => '89991234567', 'payment' => Voucher::KEY];

    protected function setUp(): void
    {
        parent::setUp();
        self::service(Counters::class)->points = [new PickupPoint('center', 'Ленина, 1')];
        self::voucher()->ready = true;
        $this->client->setServerParameter('REMOTE_ADDR', '192.0.2.'.random_int(1, 254));
        $this->configure(self::MAIL + [ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->record('79990000011', 'admin@site.test')->setRole(Role::Admin);
        $this->em->flush();
    }

    #[Group('ACMS-SHOP-0084')]
    #[Group('ACMS-US-0042')]
    public function testWayClosedToTheBuyerNamesItsReasonBesideOtherWays(): void
    {
        $this->fill();

        $link = $this->arrive(self::CART)->filter('form[action="'.self::ORDER.'"] a[href*="back="]');
        self::assertSame(Voucher::GUEST, $link->text());

        $this->configure([ShopSettings::ON_RECEIPT => '0']);
        self::assertSame(Voucher::GUEST, $this->arrive(self::CART)->filter('.flash-warning a')->text());
    }

    #[Group('ACMS-SHOP-0084')]
    #[Group('ACMS-SHOP-0114')]
    public function testWayTakesItsOwnFieldsAndSetsItsOwnTerm(): void
    {
        $this->signInBuyer();
        $this->fill();

        $page = $this->post(self::ORDER, self::BUYER + [Voucher::KEY => ['code' => 'WRONG']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('WRONG', $page->filter('[data-when="payment='.Voucher::KEY.'"] [name="'.Voucher::KEY.'[code]"]')->attr('value'));
        self::assertSame(0, $this->em->getRepository(Order::class)->count());

        $order = $this->taken();
        self::assertSame([Voucher::KEY, OrderStatus::AwaitingPayment, Voucher::DEADLINE], [$order->getPayment(), $order->getStatus(), $order->getDeadline()?->format('Y-m-d H:i')]);
        $shown = $this->client->followRedirect();
        self::assertStringContainsString(self::phrase('shop.order.deadline', ['at' => $order->getDeadline()]), $shown->text());
        self::assertSame(['Ленина, 1', Voucher::LABEL], $shown->filter('.info-value')->each(static fn (Crawler $value): string => $value->text()));
        self::assertCount(0, $shown->filter('form[action$="/pay"]'));
        self::assertSame(0, $this->announced());
    }

    #[Group('ACMS-SHOP-0114')]
    public function testRefusalOfTheStepLeavesNoOrderAndKeepsTheCart(): void
    {
        $this->signInBuyer();
        $this->fill();
        self::voucher()->late = new Refusal(new StaticMessage('Already used'));

        $page = $this->post(self::ORDER, self::BUYER + [Voucher::KEY => ['code' => Voucher::CODE]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Already used', $page->filter('.field-refusal')->text());
        self::assertSame(0, $this->em->getRepository(Order::class)->count());
        self::assertCount(1, $page->filter('tbody tr'));
    }

    /** @param list<class-string> $told */
    #[Group('ACMS-SHOP-0086')]
    #[Group('ACMS-SHOP-0115')]
    #[TestWith([false, OrderStatus::Cancelled, [], 0])]
    #[TestWith([true, OrderStatus::New, [OrderResumed::class, OrderPaid::class], 1])]
    public function testPaymentAfterCancellationIsDecidedByTheWay(bool $resume, OrderStatus $status, array $told, int $announced): void
    {
        $this->signInBuyer();
        $this->fill();
        $order = $this->taken();
        $settlement = self::service(Settlement::class);
        $heard = [];
        foreach ([OrderResumed::class, OrderPaid::class] as $event) {
            self::service(EventDispatcherInterface::class, 'event_dispatcher')->addListener($event, static function (OrderResumed|OrderPaid $happened) use (&$heard): void {
                self::assertTrue($happened instanceof OrderPaid || $happened->byPayment);
                $heard[] = $happened::class;
            });
        }

        self::assertTrue($settlement->lapse($order));
        self::assertSame([OrderStatus::Cancelled, [$order->getId()]], [$order->getStatus(), self::voucher()->cancelled]);

        self::assertSame($resume, $settlement->pay($order, $resume));
        self::service(Orders::class)->announce($order);
        self::assertSame([$status, true, $told, $announced], [$this->reread($order)->getStatus(), $order->isPaid(), $heard, $this->announced()]);
        self::assertFalse($settlement->lapse($order), 'an order that awaits no payment does not lapse');
    }

    #[Group('ACMS-SHOP-0148')]
    public function testRefusalOfPaidOrderRollsItsPaymentBack(): void
    {
        $this->signInBuyer();
        $this->fill();
        $order = $this->taken();
        $settlement = self::service(Settlement::class);
        self::assertTrue($settlement->lapse($order));
        self::service(EventDispatcherInterface::class, 'event_dispatcher')->addListener(OrderResumed::class, function () use ($order): never {
            $this->em->getConnection()->executeStatement('UPDATE shop_order SET comment = ? WHERE id = ?', ['half', $order->getId()]);

            throw new OrderRefused(new Refusal(new StaticMessage('Sold out')));
        });

        try {
            $settlement->pay($order, true);
            self::fail('a payment takes no refusal');
        } catch (OrderRefused) {
        }

        self::assertEquals(
            ['status' => OrderStatus::Cancelled->value, 'paid' => 0, 'comment' => null],
            $this->em->getConnection()->fetchAssociative('SELECT status, paid, comment FROM shop_order WHERE id = ?', [$order->getId()]),
        );
    }

    #[Group('ACMS-SHOP-0116')]
    public function testCancellationOfPaidOrderRemindsTheOwnerToReturnMoney(): void
    {
        $this->signInBuyer();
        $this->fill();
        $order = $this->taken();
        self::service(Settlement::class)->pay($order);
        $this->signInOwner();

        $this->post('/admin/shop/orders/'.$order->getId(), [OrderController::STATUS => OrderStatus::Cancelled->value]);

        self::assertSame(Voucher::REMINDER, self::toast($this->client->followRedirect(), 'warning'));
        self::assertSame([OrderStatus::Cancelled, true, false], [$this->reread($order)->getStatus(), $order->isPaid(), $order->isRefunded()]);
    }

    private function signInBuyer(): void
    {
        $buyer = $this->record('79990000021');
        $this->em->flush();
        $this->client->loginUser($buyer);
    }

    private function fill(): void
    {
        $mug = $this->product($this->category('Кружки'), 'Кружка', '450');
        $this->post(self::CART, ['product' => (string) $mug->getId()]);
        $this->client->followRedirect();
    }

    private function taken(): Order
    {
        $this->post(self::ORDER, self::BUYER + [Voucher::KEY => ['code' => Voucher::CODE]]);

        return $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
    }

    private function announced(): int
    {
        return self::service(NoticeRepository::class)->count(['event' => ShopEvent::NewOrder->key()]);
    }

    private static function voucher(): Voucher
    {
        return self::service(Voucher::class);
    }
}
