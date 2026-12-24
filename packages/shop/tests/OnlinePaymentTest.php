<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Repository\NoticeRepository;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Payments\Acquiring\PaymentCallback;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Payments\PaymentStatus;
use AdzerCMS\Payments\Tests\Fixture\Till;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\OrderPaid;
use AdzerCMS\Shop\Orders;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\Payment\OnlineWay;
use AdzerCMS\Shop\Payment\Purchase;
use AdzerCMS\Shop\Receipt;
use AdzerCMS\Shop\Settlement;
use AdzerCMS\Shop\ShopEvent;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class OnlinePaymentTest extends ShopTestCase
{
    use Configuration;
    use Delivery;

    protected function setUp(): void
    {
        parent::setUp();
        self::service(Till::class)->ready = true;
    }

    #[Group('ACMS-SHOP-0048')]
    #[Group('ACMS-SHOP-0049')]
    #[Group('ACMS-SHOP-0125')]
    #[Group('ACMS-PAY-0061')]
    #[Group('ACMS-US-0042')]
    #[TestWith([false, OrderStatus::Cancelled, PaymentStatus::Refunding, ShopEvent::OrderCancelled])]
    #[TestWith([true, OrderStatus::New, PaymentStatus::Confirmed, ShopEvent::OrderPaid])]
    public function testOverdueOrderIsCancelledAndItsLatePaymentIsReturnedOrResumesIt(bool $manual, OrderStatus $status, PaymentStatus $money, ShopEvent $told): void
    {
        $this->configure(self::MAIL);
        self::mockTime('2026-08-10 10:00');
        $order = $this->taken('anna@example.test');
        $payment = $this->billed($order);

        self::mockTime('2026-08-13 09:59');
        $this->round();
        self::assertSame(OrderStatus::AwaitingPayment, $this->reread($order)->getStatus());

        self::mockTime('2026-08-13 10:00');
        $this->round();
        self::assertSame([OrderStatus::Cancelled, PaymentStatus::Cancelled], [$this->reread($order)->getStatus(), $this->reread($payment)->getStatus()]);

        self::service(Till::class)->manual = $manual;
        $this->confirm($payment);

        self::assertSame([$status, $manual, !$manual], [$this->reread($order)->getStatus(), $order->isPaid(), $order->isRefunded()]);
        self::assertSame($money, $this->reread($payment)->getStatus());

        self::service(Orders::class)->announce($order);
        self::assertSame(
            [ShopEvent::OrderCancelled->key(), $told->key()],
            array_map(static fn (Notice $notice): string => $notice->getEvent(), self::service(NoticeRepository::class)->findBy(['recipient' => 'anna@example.test'], ['id' => 'ASC'])),
        );
    }

    #[Group('ACMS-SHOP-0125')]
    #[Group('ACMS-SHOP-0105')]
    public function testFormerPaymentPaysTheOrderAndTheExtraOneIsReturned(): void
    {
        $paid = 0;
        self::service(EventDispatcherInterface::class, 'event_dispatcher')->addListener(OrderPaid::class, static function () use (&$paid): void {
            ++$paid;
        });
        $order = $this->taken();
        $former = $this->billed($order);
        self::service(PaymentService::class)->cancel($former);
        self::service(OnlineWay::class)->offer($order);
        $latter = $this->billed($order);
        self::assertNotSame($former, $latter);

        $this->confirm($former);
        self::assertSame([OrderStatus::New, true], [$this->reread($order)->getStatus(), $order->isPaid()]);
        self::assertSame([PaymentStatus::Confirmed, PaymentStatus::Cancelled], [$this->reread($former)->getStatus(), $this->reread($latter)->getStatus()]);

        $this->confirm($latter);
        self::assertSame([OrderStatus::New, true, false], [$this->reread($order)->getStatus(), $order->isPaid(), $order->isRefunded()]);
        self::assertSame([PaymentStatus::Confirmed, PaymentStatus::Refunding], [$this->reread($former)->getStatus(), $this->reread($latter)->getStatus()]);
        self::assertSame(1, $paid);
    }

    private function taken(?string $email = null): Order
    {
        $order = new Order('Анна', '79991234567', $email, Receipt::Pickup, 'center', 'Ленина, 1', null, null, OnlineWay::KEY, null, '450.00', null, true);
        $order->hold(null, 'Кружка', null, '450.00', 1);
        self::assertNull(self::service(Settlement::class)->take($order, self::service(OnlineWay::class)->pledge(new Purchase(null, [], '450.00'), 'card')));

        return $order;
    }

    private function confirm(Payment $payment): void
    {
        self::service(PaymentService::class)->conclude(new PaymentCallback($payment->getNumber(), PaymentStatus::Confirmed));
    }

    private function round(): void
    {
        self::assertSame(Command::SUCCESS, self::command('adzercms:shop')->execute([]));
    }
}
