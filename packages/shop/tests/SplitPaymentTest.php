<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Balance\BalanceEvent;
use AdzerCMS\Balance\Ledger;
use AdzerCMS\Balance\Tests\Balances;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\NoticeRepository;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Entity\Closing;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentStatus;
use AdzerCMS\Payments\Repository\ClosingRepository;
use AdzerCMS\Payments\Tests\Fixture\Till;
use AdzerCMS\Shop\BuyerPolicy;
use AdzerCMS\Shop\Checkout;
use AdzerCMS\Shop\Controller\Admin\OrderController;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Orders;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\Payment\BalanceWay;
use AdzerCMS\Shop\PickupPoint;
use AdzerCMS\Shop\Settlement;
use AdzerCMS\Shop\ShopSettings;
use AdzerCMS\Shop\Tests\Fixture\Counters;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;

use function Symfony\Component\Translation\t;

final class SplitPaymentTest extends ShopTestCase
{
    use Balances;
    use Configuration;
    use Delivery;

    private const CART = '/shop/cart';
    private const ORDER = '/shop/order';
    private const FORM = 'form[action="/shop/order"]';
    private const PART = 'input[type="checkbox"][name="online[balance]"]';
    private const TYPED = ['name' => 'Анна', 'phone' => '89991234567', 'payment' => 'online.card'];

    private User $buyer;
    private Payment $advance;

    protected function setUp(): void
    {
        parent::setUp();
        self::service(Counters::class)->points = [new PickupPoint('center', 'Ленина, 1')];
        self::till()->ready = true;
        $this->client->setServerParameter('REMOTE_ADDR', '192.0.2.'.random_int(1, 254));
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ONLINE => '1', ShopSettings::BALANCE => '1']);
        $this->buyer = $this->record('79990000021', 'anna@example.test');
        $this->advance = (new Payment([], '300.00', 'card', 'Пополнение', '79990000021', null, null, 'http://localhost/', new \DateInterval('P1D')))->confirm('300.00', null)->markAdvance(true);
        $this->em->persist($this->advance);
        $this->em->flush();
        self::service(Ledger::class)->credit($this->buyer, '300.00', '', $this->advance);
        $this->client->loginUser($this->buyer);
        $mug = $this->product($this->category('Кружки'), 'Кружка', '225');
        $this->post(self::CART, ['product' => (string) $mug->getId(), 'quantity' => '2']);
        $this->client->followRedirect();
    }

    #[Group('ACMS-SHOP-0292')]
    #[Group('ACMS-SHOP-0293')]
    #[Group('ACMS-SHOP-0032')]
    #[Group('ACMS-US-0042')]
    public function testBuyerPaysPartFromTheBalanceAndTheRestOnlineWithReceiptsOnEachPart(): void
    {
        $page = $this->arrive(self::CART);
        $form = $page->filter(self::FORM);
        self::assertSame(
            [self::phrase(t('shop.payment.part', ['part' => Money::precise('300'), 'due' => Money::precise('150')]))],
            array_values(array_unique($form->filter(self::PART)->closest('label')?->each(static fn (Crawler $label): string => $label->text()) ?? [])),
        );

        $this->submitWith($form->form(), self::TYPED);
        $order = $this->order();
        $payment = $this->billed($order);
        self::assertResponseRedirects('/payment/'.$payment->getNumber(), 303);
        self::assertSame([OrderStatus::AwaitingPayment, false, '300.00', '150.00'], [$order->getStatus(), $order->isPaid(), $order->getFromBalance(), $payment->getAmount()]);
        self::assertSame('0.00', $this->account($this->buyer)->getBalance());
        $shown = $this->arrive(self::ORDER.'/'.$order->getKey())->filter('tfoot tr')->each(static fn (Crawler $row): array => $row->filter('th')->each(static fn (Crawler $cell): string => $cell->text()));
        self::assertSame([[self::phrase('shop.payment.balance'), self::sum('300')], [self::phrase('shop.payment.online'), self::sum('150')]], \array_slice($shown, -2));

        $order = $this->reread($order);
        $payment = $this->billed($order)->markAdvance(true);
        $this->em->flush();
        self::confirm($payment, 'till-1');
        self::assertSame([OrderStatus::New, true], [$this->reread($order)->getStatus(), $order->isPaid()]);

        self::assertNull(self::service(Orders::class)->stage($order, OrderStatus::Done));
        self::assertEqualsCanonicalizing([
            [$payment->getId(), '150.00', [['Кружка', 1, '150.00']]],
            [$this->advance->getId(), '300.00', [['Кружка', 1, '75.00'], ['Кружка', 1, '225.00']]],
        ], array_map(static fn (Closing $closing): array => [
            $closing->getPayment()->getId(),
            $closing->getAmount(),
            array_map(static fn (array $item): array => [$item['name'], $item['quantity'], $item['price']], $closing->getItems()),
        ], self::service(ClosingRepository::class)->findAll()));
    }

    #[Group('ACMS-SHOP-0292')]
    #[Group('ACMS-US-0042')]
    #[TestWith(['0', '0', '300.00', '150.00'])]
    #[TestWith(['200', '0', '250.00', '200.00'])]
    #[TestWith(['450', '0', null, null])]
    #[TestWith(['0', '150', null, null])]
    public function testPartLeavesTheOnlinePaymentItsFloorAndGivesWayToTheWholeBalance(string $floor, string $more, ?string $part, ?string $due): void
    {
        self::till()->floor = $floor;
        $this->fund($this->reread($this->buyer), $more);

        $mark = $this->arrive(self::CART)->filter(self::PART);

        self::assertCount(null === $part ? 0 : 2, $mark, 'a mark for each online method');
        if (null !== $part) {
            self::assertSame([$part, true], [$mark->attr('value'), null !== $mark->attr('checked')]);
            self::assertStringContainsString(self::sum((string) $due), (string) $mark->closest('label')?->text());
        }
    }

    #[Group('ACMS-SHOP-0292')]
    #[Group('ACMS-US-0042')]
    public function testOrderWithoutTheMarkIsPaidOnlineAsAWhole(): void
    {
        $page = $this->post(self::ORDER, [...self::TYPED, 'phone' => '12', 'online' => ['balance' => '']]);
        self::assertNull($page->filter(self::PART)->attr('checked'), 'the taken off mark stays off');

        $this->post(self::ORDER, [...self::TYPED, 'online' => ['balance' => '']]);

        $order = $this->order();
        self::assertSame(['0.00', '450.00', '300.00'], [$order->getFromBalance(), $this->billed($order)->getAmount(), $this->account($this->buyer)->getBalance()]);
    }

    #[Group('ACMS-SHOP-0292')]
    #[TestWith(['400.00', 'balance.refusal.short'])]
    #[TestWith(['450.00', 'shop.refusal.part'])]
    #[TestWith(['300.00', 'shop.refusal.part', '200'])]
    public function testSumOfTheMarkThatNoLongerFitsOpensTheFormAgain(string $asked, string $reason, string $floor = '0'): void
    {
        self::till()->floor = $floor;

        $page = $this->post(self::ORDER, [...self::TYPED, 'online' => ['balance' => $asked]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(self::phrase($reason, ['sum' => Money::precise('100')]), $page->filter('.field-refusal')->text());
        self::assertSame([0, '300.00'], [$this->em->getRepository(Order::class)->count(), $this->account($this->buyer)->getBalance()]);
    }

    #[Group('ACMS-SHOP-0294')]
    #[Group('ACMS-US-0042')]
    public function testChosenDeliveryRecountsTheWaysOfPayment(): void
    {
        $this->configure([ShopSettings::DELIVERY => '1', ShopSettings::DELIVERY_PRICE => '200']);
        $this->fund($this->reread($this->buyer), '200');
        $page = $this->arrive(self::CART);
        self::assertContains('balance', self::ways($page));
        self::assertCount(2, $page->filter('fieldset[hx-post="'.self::ORDER.'"][hx-target="#order-discounts"] input[name="receipt"]'));
        self::assertStringContainsString(self::sum('200'), (string) $page->filter('input[name="receipt"][value="delivery"]')->closest('label')?->text());
        $total = static fn (Crawler $page): string => $page->filter('#order-totals tr')->last()->text();
        self::assertStringContainsString(self::sum('450'), $total($page));

        foreach (['delivery' => [0, '500.00', '150', '650'], 'pickup' => [1, null, null, '450']] as $receipt => [$whole, $part, $due, $sum]) {
            $page = $this->post(self::ORDER, [...self::TYPED, 'receipt' => $receipt, Checkout::RECOUNT => '1']);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString(self::sum($sum), $total($page));
            self::assertCount($whole, array_keys(self::ways($page), 'balance', true));
            $mark = $page->filter(self::PART);
            self::assertSame($part, $mark->count() > 0 ? $mark->attr('value') : null);
            self::assertStringContainsString(null === $due ? '' : self::sum($due), (string) ($mark->count() > 0 ? $mark->closest('label')?->text() : ''));
        }

        $this->configure([ShopSettings::ONLINE => '0']);
        $page = $this->post(self::ORDER, [...self::TYPED, 'receipt' => 'delivery', Checkout::RECOUNT => '1']);
        self::assertCount(1, $page->filter('#order-payments .flash-warning a[href^="/payment?amount="]'));
        self::assertCount(2, $page->filter('input[name="receipt"]'), 'the buyer returns to the receipt the balance covers');
    }

    #[Group('ACMS-SHOP-0295')]
    #[Group('ACMS-SHOP-0049')]
    #[Group('ACMS-US-0042')]
    #[TestWith([false, PaymentStatus::Refunding, '300.00', 0])]
    #[TestWith([true, PaymentStatus::Confirmed, '450.00', 1])]
    public function testLapsedOrderReturnsThePartAndTheLatePaymentNeverResumesIt(bool $manual, PaymentStatus $money, string $balance, int $told): void
    {
        $this->configure(self::MAIL);
        $order = $this->taken();
        $payment = $this->billed($order);

        self::assertTrue(self::service(Settlement::class)->lapse($order));
        self::assertSame([OrderStatus::Cancelled, true], [$this->reread($order)->getStatus(), $order->isRefunded()]);
        self::assertSame([PaymentStatus::Cancelled, '300.00'], [$this->reread($payment)->getStatus(), $this->account($this->buyer)->getBalance()]);

        self::till()->manual = $manual;
        self::confirm($payment, 'till-1');

        self::assertSame([OrderStatus::Cancelled, false, true], [$this->reread($order)->getStatus(), $order->isPaid(), $order->isRefunded()]);
        self::assertSame([$money, $balance], [$this->reread($payment)->getStatus(), $this->account($this->buyer)->getBalance()]);
        self::assertSame($told, self::service(NoticeRepository::class)->count(['event' => BalanceEvent::PaymentReceived->key()]));
    }

    #[Group('ACMS-SHOP-0295')]
    #[Group('ACMS-PAY-0057')]
    #[Group('ACMS-US-0043')]
    #[TestWith([false, 'shop.flash.refunding_parts', 'shop.flash.return_receipt', PaymentStatus::Refunding])]
    #[TestWith([true, 'shop.flash.refunded', 'shop.flash.return_money', PaymentStatus::Confirmed])]
    public function testCancellationByTheOwnerReturnsEachPartItsOwnWay(bool $manual, string $returned, string $reminder, PaymentStatus $money): void
    {
        $order = $this->taken();
        $payment = $this->billed($order)->markAdvance(true);
        $this->em->flush();
        self::confirm($payment, 'till-1');
        self::service(Orders::class)->stage($order, OrderStatus::Done);
        $closings = self::service(ClosingRepository::class)->findAll();
        self::assertCount(2, $closings);
        foreach ($closings as $closing) {
            $closing->send();
        }
        $this->em->flush();
        self::till()->manual = $manual;
        $this->signInOwner();

        $this->post('/admin/shop/orders/'.$order->getId(), [OrderController::STATUS => OrderStatus::Cancelled->value]);

        $shown = $this->client->followRedirect();
        $sum = ['number' => $order->getId(), 'part' => Money::precise('300')];
        self::assertSame(self::phrase($returned, $sum + ['sum' => Money::precise($manual ? '300' : '150')]), self::toast($shown, 'success'));
        self::assertSame(self::phrase($reminder, $sum + ['sum' => Money::precise('150')]), self::toast($shown, 'warning'));
        $order = $this->reread($order);
        self::assertSame([OrderStatus::Cancelled, true], [$order->getStatus(), $order->isRefunded()]);
        self::assertSame([$money, '300.00'], [$this->reread($payment)->getStatus(), $this->account($this->buyer)->getBalance()]);
        self::assertSame(
            [$this->advance->getId()],
            array_values(array_map(static fn (Closing $closing): ?int => $closing->getPayment()->getId(), array_filter(self::service(ClosingRepository::class)->findAll(), static fn (Closing $closing): bool => $closing->isReturned()))),
            'the bank sends the return receipt of its own payment',
        );
        self::assertInstanceOf(Refusal::class, self::service(Settlement::class)->cancel($order), 'the part returns once');
    }

    #[Group('ACMS-SHOP-0302')]
    #[Group('ACMS-US-0042')]
    public function testRecordWithAnUnpaidPartIsNotDeleted(): void
    {
        $policy = self::service(BuyerPolicy::class);
        $order = $this->taken();
        $refusal = $policy->deletionRefusal($this->buyer) ?? self::fail('the part waits for the rest');
        self::assertSame(['key' => $order->getKey()], $refusal->params);

        self::service(Settlement::class)->lapse($order);
        self::assertNull($policy->deletionRefusal($this->buyer));
    }

    #[Group('ACMS-SHOP-0302')]
    #[Group('ACMS-SHOP-0116')]
    #[Group('ACMS-US-0043')]
    #[TestWith(['online.card', '300'])]
    #[TestWith([BalanceWay::KEY, '450'])]
    public function testOwnerReturnsTheMoneyOfADeletedBuyer(string $way, string $owed): void
    {
        if (BalanceWay::KEY === $way) {
            $this->fund($this->reread($this->buyer), '150');
        }
        $order = $this->taken(['payment' => $way]);
        if (BalanceWay::KEY !== $way) {
            self::confirm($this->billed($order), 'till-1');
        }
        $this->em->getConnection()->executeStatement('UPDATE shop_order SET buyer_id = NULL WHERE id = ?', [$order->getId()]);
        $this->em->refresh($order);

        $outcome = self::service(Orders::class)->stage($order, OrderStatus::Cancelled);

        self::assertNotInstanceOf(Refusal::class, $outcome);
        self::assertNotNull($outcome?->reminder);
        self::assertSame(self::phrase(t('shop.flash.return_money', ['number' => $order->getId(), 'sum' => Money::precise($owed)])), self::phrase($outcome->reminder));
        self::assertSame(OrderStatus::Cancelled, $this->reread($order)->getStatus());
    }

    /** @param array<string, string> $fields */
    private function taken(array $fields = []): Order
    {
        $this->post(self::ORDER, [...self::TYPED, 'online' => ['balance' => '300.00'], ...$fields]);

        return $this->order();
    }

    private function order(): Order
    {
        return $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
    }

    /** @return list<string> */
    private static function ways(Crawler $page): array
    {
        return $page->filter('input[name="payment"]')->each(static fn (Crawler $way): string => (string) $way->attr('value'));
    }

    private static function sum(string $amount): string
    {
        return self::phrase(Money::precise($amount));
    }

    private static function till(): Till
    {
        return self::service(Till::class);
    }
}
