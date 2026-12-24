<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Balance\Ledger;
use AdzerCMS\Balance\Tests\Balances;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Entity\Closing;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\ItemSubject;
use AdzerCMS\Payments\PaymentRevoking;
use AdzerCMS\Payments\PaymentStatus;
use AdzerCMS\Payments\Repository\ClosingRepository;
use AdzerCMS\Payments\Tests\Fixture\Till;
use AdzerCMS\Realtime\Tests\Heralded;
use AdzerCMS\Shop\Controller\Admin\OrderController;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\LiveOrders;
use AdzerCMS\Shop\OrderCancelled;
use AdzerCMS\Shop\OrderPaid;
use AdzerCMS\Shop\OrderReceipts;
use AdzerCMS\Shop\OrderRefused;
use AdzerCMS\Shop\OrderResumed;
use AdzerCMS\Shop\Orders;
use AdzerCMS\Shop\OrderSlice;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\Payment\BalanceWay;
use AdzerCMS\Shop\Payment\OnlineWay;
use AdzerCMS\Shop\Payment\OnReceiptWay;
use AdzerCMS\Shop\Payment\Purchase;
use AdzerCMS\Shop\Place\Places;
use AdzerCMS\Shop\Receipt;
use AdzerCMS\Shop\SaleChanged;
use AdzerCMS\Shop\Settlement;
use AdzerCMS\Shop\ShopSettings;
use AdzerCMS\Shop\Tests\Fixture\Weights;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Translation\StaticMessage;

use function Symfony\Component\Translation\t;

/** @phpstan-import-type Item from Payment */
final class OrderAdminTest extends ShopTestCase
{
    use Balances;
    use Configuration;
    use Heralded;

    private const LIST = '/admin/shop/orders';

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInOwner();
    }

    #[Group('ACMS-SHOP-0082')]
    public function testModuleAddsItsPartToOrderPages(): void
    {
        $order = $this->order('Анна', OnReceiptWay::KEY);
        $weights = self::service(Weights::class);
        $weights->ready = true;

        foreach ([Places::ORDER => '/shop/order/'.$order->getKey(), Places::ADMIN_ORDER => self::LIST.'/'.$order->getId()] as $place => $address) {
            $weights->place = $place;
            self::assertSame([$place.' '.$order->getId()], $this->arrive($address)->filter('input[name="part"]')->each(static fn (Crawler $part): ?string => $part->attr('value')));
        }
        $weights->place = Places::PURCHASES;
        self::assertSame([Places::PURCHASES.' '], $this->arrive('/cabinet/orders')->filter('input[name="part"]')->each(static fn (Crawler $part): ?string => $part->attr('value')));
    }

    #[Group('ACMS-SHOP-0028')]
    #[Group('ACMS-US-0043')]
    public function testTabsSplitOrdersByStatusWithCountsAndMenuCountsNewOnes(): void
    {
        $this->order('Анна', OnReceiptWay::KEY);
        $this->order('Борис', OnReceiptWay::KEY);
        $this->order('Вера', OnReceiptWay::KEY, OrderStatus::InProgress);
        $this->order('Глеб', OnlineWay::KEY);
        $this->order('Дина', OnReceiptWay::KEY, OrderStatus::Done);
        $this->order('Егор', OnReceiptWay::KEY, OrderStatus::Cancelled);

        $page = $this->arrive(self::LIST);

        self::assertSame('2', trim($page->filter('a.nav-item[href="'.self::LIST.'"] .badge')->text()));
        self::assertSame(
            [self::phrase('shop.slice.new', ['count' => 2]), self::phrase('shop.slice.progress', ['count' => 1]), self::phrase('shop.slice.awaiting', ['count' => 1]), self::phrase('shop.slice.closed', ['count' => 2])],
            $page->filter('nav.tabs a[hx-select]')->each(static fn (Crawler $tab): string => trim($tab->text())),
        );
        self::assertEqualsCanonicalizing(['Анна', 'Борис'], self::names($page));
        self::assertEqualsCanonicalizing(['Дина', 'Егор'], self::names($this->fragment(self::LIST.'?'.Orders::SLICE.'='.OrderSlice::Closed->value)));
    }

    #[Group('ACMS-SHOP-0029')]
    #[Group('ACMS-UI-0196')]
    #[Group('ACMS-US-0043')]
    public function testNewOrderAndStatusChangeRefreshListOfOperators(): void
    {
        $this->herald(new LiveOrders());
        $staff = [['staff:localhost']];

        $order = $this->order('Анна', OnReceiptWay::KEY);
        self::assertSame($staff, $this->released(), 'a new order reaches the list and the menu counter of the operators');

        $order->stage(OrderStatus::InProgress);
        $this->em->flush();
        self::assertSame($staff, $this->released(), 'the status change moves the order to its tab');

        self::assertCount(1, $this->arrive(self::LIST)->filter('#rows[data-live]'), 'the order list is a live block');
    }

    #[Group('ACMS-US-0043')]
    #[DataProvider('terms')]
    public function testSearchFindsOrderByNumberNameAndContacts(string $term, string $found): void
    {
        $this->order('Анна', OnReceiptWay::KEY, phone: '00000000000', email: 'anna@site.test');
        $boris = $this->order('Борис', OnReceiptWay::KEY, phone: '79990000003');

        $term = '#' === $term ? (string) $boris->getId() : $term;

        self::assertSame([$found], self::names($this->fragment(self::LIST.'?q='.rawurlencode($term))));
    }

    /** @return iterable<string, array{string, string}> */
    public static function terms(): iterable
    {
        yield 'number' => ['#', 'Борис'];
        yield 'name' => ['анн', 'Анна'];
        yield 'phone as typed' => ['+7 (999) 000-00-03', 'Борис'];
        yield 'email' => ['anna@', 'Анна'];
    }

    #[Group('ACMS-US-0043')]
    #[Group('ACMS-FLOW-0002')]
    public function testOrdersAreFilteredByPaymentAndByThePeriodTheyArrivedIn(): void
    {
        $this->order('Анна', OnReceiptWay::KEY);
        $former = $this->order('Борис', 'OPOTOPO', OrderStatus::New);
        $this->em->getConnection()->update('shop_order', ['arrived' => '2024-03-15 12:00:00'], ['id' => $former->getId()]);

        $page = $this->arrive(self::LIST);

        self::assertEqualsCanonicalizing(['', OnReceiptWay::KEY, 'OPOTOPO'], $page->filter('select[name="payment"] option')->each(static fn (Crawler $option): string => (string) $option->attr('value')),
            'the filter offers the payments the orders have');
        self::assertContains('2024', $page->filter('select[name="year"] option')->each(static fn (Crawler $option): string => (string) $option->attr('value')), 'the years start from the first order');
        self::assertEqualsCanonicalizing(['Анна', 'Борис'], self::names($page), 'without a period the list shows the whole term');
        self::assertSame(['Анна'], self::names($this->fragment(self::LIST.'?payment='.OnReceiptWay::KEY)));
        self::assertSame(['Борис'], self::names($this->fragment(self::LIST.'?scale=month&year=2024&month=3')));
    }

    #[Group('ACMS-SHOP-0027')]
    #[Group('ACMS-US-0043')]
    public function testOrderPageShowsBuyerAndChangesStatusButNeverToAwaitingPayment(): void
    {
        $order = $this->order('Анна', OnlineWay::KEY, email: 'anna@site.test');
        $page = '/admin/shop/orders/'.$order->getId();

        $shown = $this->arrive($page);
        self::assertSame(['tel:+79991234567', 'mailto:anna@site.test'], $shown->filter('a.info-value')->each(static fn (Crawler $link): ?string => $link->attr('href')));
        self::assertSame(
            ['', ...array_map(static fn (OrderStatus $status): string => $status->value, OrderStatus::MANUAL)],
            $shown->filter('select[name="'.OrderController::STATUS.'"] option')->each(static fn (Crawler $option): string => (string) $option->attr('value')),
        );

        $refused = $this->post($page, [OrderController::STATUS => OrderStatus::AwaitingPayment->value]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(self::phrase('shop.refusal.status'), $refused->filter('.flash-error')->text());

        $this->post($page, [OrderController::STATUS => OrderStatus::InProgress->value]);
        self::assertResponseRedirects($page, 303);
        self::assertSame(self::phrase('shop.flash.staged', ['number' => $order->getId()]), self::toast($this->client->followRedirect(), 'success'));
        self::assertSame(OrderStatus::InProgress, $this->reread($order)->getStatus());
    }

    #[Group('ACMS-SHOP-0315')]
    #[Group('ACMS-US-0043')]
    public function testCardOfTheUserListsAllOrdersAndTheOrderLeadsBack(): void
    {
        $buyer = $this->record('79990000002');
        $done = $this->order('Анна', OnReceiptWay::KEY, OrderStatus::Done, buyer: $buyer);
        $this->order('Анна', OnReceiptWay::KEY, buyer: $buyer);
        $this->order('Борис', OnReceiptWay::KEY);
        $card = '/admin/users/'.$buyer->getId();

        $orders = $this->fragment($card.'?tab=orders');

        self::assertSame(['Анна', 'Анна'], self::names($orders));
        self::assertContains(self::LIST.'/'.$done->getId(), $orders->filter('tbody tr')->each(static fn (Crawler $row): ?string => $row->attr('data-href')));
        self::assertCount(1, $this->arrive(self::LIST.'/'.$done->getId())->filter('.info-value a[href="'.$card.'"]'));
    }

    #[Group('ACMS-SHOP-0031')]
    #[Group('ACMS-US-0043')]
    public function testCancelledOrderReturnsMoneyToTheBalanceOnceAndForGood(): void
    {
        $buyer = $this->record('79990000021');
        $order = $this->order('Анна', BalanceWay::KEY, buyer: $buyer);
        $order->takeFromBalance('450.00');
        $order->settle();
        $this->em->flush();
        $page = '/admin/shop/orders/'.$order->getId();

        $this->post($page, [OrderController::STATUS => OrderStatus::Cancelled->value]);

        self::assertResponseRedirects($page, 303);
        $shown = $this->client->followRedirect();
        self::assertSame(self::phrase(t('shop.flash.refunded', ['number' => $order->getId(), 'sum' => Money::precise('450')])), self::toast($shown, 'success'));
        self::assertCount(0, $shown->filter('select[name="'.OrderController::STATUS.'"]'));
        self::assertSame([OrderStatus::Cancelled, '450.00'], [$this->reread($order)->getStatus(), $this->account($buyer)->getBalance()]);

        $refused = $this->post($page, [OrderController::STATUS => OrderStatus::InProgress->value]);
        self::assertSame(self::phrase('shop.refusal.refunded'), $refused->filter('.flash-error')->text());
        self::assertInstanceOf(Refusal::class, self::service(Settlement::class)->cancel($this->reread($order)));
        self::assertSame('450.00', $this->account($buyer)->getBalance(), 'a parallel cancellation returns nothing twice');
    }

    #[Group('ACMS-SHOP-0032')]
    #[Group('ACMS-SHOP-0033')]
    #[Group('ACMS-PAY-0057')]
    #[Group('ACMS-US-0042')]
    #[Group('ACMS-US-0043')]
    public function testDoneOrderFromTheBalanceClosesTheAdvanceAndItsCancellationRemindsOfTheReceipt(): void
    {
        $buyer = $this->record('79990000021');
        $advance = $this->paid('1000.00');
        self::service(Ledger::class)->credit($buyer, '1000.00', '', $advance);
        $order = $this->order('Анна', BalanceWay::KEY, buyer: $buyer);
        self::assertNull($this->spend($order, $buyer));
        $page = '/admin/shop/orders/'.$order->getId();
        self::assertSame([], $this->closings(), 'goods not handed over yet');

        $this->post($page, [OrderController::STATUS => OrderStatus::Done->value]);
        self::assertSame([[$advance->getId(), '450.00', [['Кружка', 1, '450.00', 'goods']], '79991234567']], $this->closings());

        $this->post($page, [OrderController::STATUS => OrderStatus::InProgress->value]);
        self::assertSame([], $this->closings(), 'the unsent receipt leaves with the status');

        $this->post($page, [OrderController::STATUS => OrderStatus::Done->value]);
        self::service(ClosingRepository::class)->findOneBy([])?->send();
        $this->em->flush();
        $this->post($page, [OrderController::STATUS => OrderStatus::Cancelled->value]);

        self::assertSame(self::phrase('shop.flash.return_receipt', ['number' => $order->getId()]), self::toast($this->client->followRedirect(), 'warning'));
        self::assertSame('1000.00', $this->account($buyer)->getBalance());
    }

    /** @param list<list<array{string, int, string, string}>> $closed */
    #[Group('ACMS-SHOP-0032')]
    #[Group('ACMS-PAY-0060')]
    #[Group('ACMS-US-0042')]
    #[TestWith([true, [[['Кружка', 1, '450.00', 'goods']]]])]
    #[TestWith([false, []])]
    public function testDoneOrderPaidOnlineClosesGoodsOfPaymentWithAdvanceReceipt(bool $advance, array $closed): void
    {
        $order = $this->order('Анна', OnlineWay::KEY);
        $order->hold(null, 'Модель', null, '100.00', 1, delivered: false);
        $order->bill((int) $this->paid('550.00', self::service(OrderReceipts::class)->due($order))->markAdvance($advance)->getId());
        $order->settle();
        $this->em->flush();

        $this->post('/admin/shop/orders/'.$order->getId(), [OrderController::STATUS => OrderStatus::Done->value]);

        self::assertSame($closed, array_column($this->closings(), 2));
        self::assertSame(OrderStatus::Done, $this->reread($order)->getStatus());
    }

    #[Group('ACMS-SHOP-0046')]
    #[Group('ACMS-BAL-0013')]
    public function testOrderWithoutDeliveryPaidFromTheBalanceClosesItsAdvanceAtOnce(): void
    {
        $buyer = $this->record('79990000021');
        self::service(Ledger::class)->credit($buyer, '1000.00', '', $this->paid('1000.00'));
        $order = new Order('Анна', '79991234567', 'anna@site.test', Receipt::None, null, null, null, null, BalanceWay::KEY, null, '450.00', $buyer, true);
        $order->hold(null, 'Модель', null, '450.00', 1, delivered: false, subject: ItemSubject::IntellectualActivity);

        self::assertNull($this->spend($order, $buyer));

        self::assertSame([OrderStatus::Done, true], [$this->reread($order)->getStatus(), $order->isPaid()]);
        self::assertSame([[['Модель', 1, '450.00', 'intellectual_activity']]], array_column($this->closings(), 2));
    }

    #[Group('ACMS-SHOP-0017')]
    #[TestWith([null, OrderStatus::AwaitingPayment])]
    #[TestWith([OrderStatus::Cancelled, OrderStatus::Cancelled])]
    public function testRevokedConfirmationReturnsOrderToAwaitingPayment(?OrderStatus $before, OrderStatus $after): void
    {
        $payment = $this->paid('450.00');
        $order = $this->order('Анна', OnlineWay::KEY);
        $order->bill((int) $payment->getId());
        $order->settle();
        $order->stage($before ?? $order->getStatus());
        $this->em->flush();

        self::service(EventDispatcherInterface::class, 'event_dispatcher')->dispatch(new PaymentRevoking($payment));
        $this->em->flush();

        $order = $this->reread($order);
        self::assertSame([$after, false], [$order->getStatus(), $order->isPaid()]);
    }

    #[Group('ACMS-SHOP-0086')]
    #[Group('ACMS-PAY-0061')]
    #[Group('ACMS-US-0043')]
    public function testCancelledOrderWithdrawsItsPendingPayment(): void
    {
        $payment = new Payment([], '450.00', 'card', 'Оплата', '79991234567', null, null, 'http://localhost/', new \DateInterval('P1D'));
        $this->em->persist($payment);
        $this->em->flush();
        $order = $this->order('Анна', OnlineWay::KEY);
        $order->bill((int) $payment->getId());
        $this->em->flush();

        $this->post(self::LIST.'/'.$order->getId(), [OrderController::STATUS => OrderStatus::Cancelled->value]);

        self::assertSame([OrderStatus::Cancelled, PaymentStatus::Cancelled], [$this->reread($order)->getStatus(), $this->reread($payment)->getStatus()]);
    }

    #[Group('ACMS-SHOP-0116')]
    #[Group('ACMS-SHOP-0126')]
    #[Group('ACMS-US-0043')]
    #[TestWith([false, 'success', 'shop.flash.refunding', PaymentStatus::Refunding])]
    #[TestWith([true, 'warning', 'shop.flash.return_money', PaymentStatus::Confirmed])]
    public function testCancellationOfOrderPaidOnlineReturnsMoneyOrRemindsOfIt(bool $manual, string $kind, string $message, PaymentStatus $money): void
    {
        $till = self::service(Till::class);
        $till->ready = true;
        $till->manual = $manual;
        $payment = $this->paid('450.00');
        $order = $this->order('Анна', OnlineWay::KEY);
        $order->bill((int) $payment->getId());
        $order->settle();
        $this->em->flush();

        $this->post(self::LIST.'/'.$order->getId(), [OrderController::STATUS => OrderStatus::Cancelled->value]);

        self::assertSame(self::phrase($message, ['number' => $order->getId(), 'sum' => Money::precise('450')]), self::toast($this->client->followRedirect(), $kind));
        self::assertSame([OrderStatus::Cancelled, $manual, !$manual], [$this->reread($order)->getStatus(), $order->isPaid(), $order->isRefunded()]);
        self::assertSame($money, $this->reread($payment)->getStatus());
    }

    #[Group('ACMS-SHOP-0105')]
    public function testPaymentOfCancelledOrderIsNotToldToModules(): void
    {
        $told = 0;
        self::service(EventDispatcherInterface::class, 'event_dispatcher')->addListener(OrderPaid::class, static function () use (&$told): void {
            ++$told;
        });
        $order = $this->order('Анна', OnlineWay::KEY, OrderStatus::Cancelled);

        self::service(Settlement::class)->pay($order);

        self::assertSame([OrderStatus::Cancelled, true, 0], [$order->getStatus(), $order->isPaid(), $told]);
    }

    #[Group('ACMS-SHOP-0105')]
    public function testCancellationAndReturnToWorkAreToldToModulesOnce(): void
    {
        $told = [];
        $outer = $this->em->getConnection()->getTransactionNestingLevel();
        foreach ([OrderCancelled::class, OrderResumed::class] as $event) {
            self::service(EventDispatcherInterface::class, 'event_dispatcher')->addListener($event, function (OrderCancelled|OrderResumed $happened) use (&$told, $outer): void {
                $told[] = [$happened::class, $happened->order->getStatus(), $this->em->getConnection()->getTransactionNestingLevel() > $outer];
            });
        }
        $order = $this->order('Анна', OnReceiptWay::KEY);

        foreach ([OrderStatus::Cancelled, OrderStatus::Cancelled, OrderStatus::New, OrderStatus::InProgress] as $status) {
            self::assertNotInstanceOf(Refusal::class, self::service(Orders::class)->stage($order, $status));
        }

        self::assertSame([[OrderCancelled::class, OrderStatus::Cancelled, true], [OrderResumed::class, OrderStatus::New, true]], $told);
    }

    #[Group('ACMS-SHOP-0266')]
    public function testSaleIsToldToModulesOnceAtEachTurn(): void
    {
        $told = [];
        self::service(EventDispatcherInterface::class, 'event_dispatcher')->addListener(SaleChanged::class, static function (SaleChanged $changed) use (&$told): void {
            $told[] = $changed->order->isSold();
        });

        $received = $this->order('Анна', OnReceiptWay::KEY);
        foreach ([OrderStatus::InProgress, OrderStatus::Done, OrderStatus::Done, OrderStatus::InProgress, OrderStatus::Done, OrderStatus::Cancelled, OrderStatus::Cancelled, OrderStatus::New] as $status) {
            self::assertNotInstanceOf(Refusal::class, self::service(Orders::class)->stage($received, $status));
        }
        $online = $this->order('Борис', OnlineWay::KEY, OrderStatus::AwaitingPayment);
        self::service(Settlement::class)->pay($online);
        self::service(Settlement::class)->stage($online, OrderStatus::InProgress);
        self::service(Settlement::class)->revoke($online);
        self::assertSame([true, false, true, false, true, false], $told, 'an order with payment on receipt is sold once handed over, a payment taken back undoes the sale');
    }

    #[Group('ACMS-SHOP-0148')]
    #[Group('ACMS-US-0043')]
    public function testModuleRefusesToReturnCancelledOrderToWork(): void
    {
        $order = $this->order('Анна', OnReceiptWay::KEY, OrderStatus::Cancelled);
        self::service(EventDispatcherInterface::class, 'event_dispatcher')->addListener(OrderResumed::class, static fn () => throw new OrderRefused(new Refusal(new StaticMessage('Sold out'))));

        $page = $this->post(self::LIST.'/'.$order->getId(), [OrderController::STATUS => OrderStatus::New->value]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Sold out', $page->filter('.flash-error')->text());
        self::assertSame(OrderStatus::Cancelled, $this->em->find(Order::class, $order->getId())?->getStatus());
    }

    /** @param list<Item> $items */
    private function paid(string $amount, array $items = []): Payment
    {
        $payment = (new Payment($items, $amount, 'card', 'Оплата', '79991234567', null, null, 'http://localhost/', new \DateInterval('P1D')))
            ->confirm($amount, null)
            ->markAdvance(true);
        $this->em->persist($payment);
        $this->em->flush();

        return $payment;
    }

    /** @return list<array{?int, string, list<array{string, int, string, ?string}>, ?string}> */
    private function closings(): array
    {
        return array_map(
            static fn (Closing $closing): array => [
                $closing->getPayment()->getId(),
                $closing->getAmount(),
                array_map(static fn (array $item): array => [$item['name'], $item['quantity'], $item['price'], $item['subject'] ?? null], $closing->getItems()),
                $closing->getPhone(),
            ],
            self::service(ClosingRepository::class)->findAll(),
        );
    }

    private function spend(Order $order, User $buyer): ?Refusal
    {
        $this->configure([ShopSettings::BALANCE => '1']);

        return self::service(Settlement::class)->take($order, self::service(BalanceWay::class)->pledge(new Purchase($buyer, [], $order->getTotal()), null));
    }

    private function order(string $name, string $payment, ?OrderStatus $status = null, string $phone = '79991234567', ?string $email = null, ?User $buyer = null): Order
    {
        $order = new Order($name, $phone, $email, Receipt::Pickup, 'center', 'Ленина, 1', null, null, $payment, null, '450.00', $buyer, OnReceiptWay::KEY !== $payment);
        $order->hold(null, 'Кружка', null, '450.00', 1);
        if (null !== $status) {
            $order->stage($status);
        }
        $this->em->persist($order);
        $this->em->flush();

        return $order;
    }

    /** @return list<string> */
    private static function names(Crawler $listing): array
    {
        return self::firstCells($listing, '.clip');
    }
}
