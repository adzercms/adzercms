<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Balance\EntryKind;
use AdzerCMS\Balance\Ledger;
use AdzerCMS\Balance\Tests\Balances;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Tests\Fixture\Till;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Orders;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\PickupPoint;
use AdzerCMS\Shop\Settlement;
use AdzerCMS\Shop\ShopSettings;
use AdzerCMS\Shop\Tests\Fixture\Counters;
use AdzerCMS\Shop\Tests\Stand\Dollars;
use PHPUnit\Framework\Attributes\Group;

final class CurrencyBalanceTest extends ShopTestCase
{
    use Balances;
    use Configuration;
    use Delivery;

    private const string CART = '/shop/cart';
    private const string ORDER = '/shop/order';
    private const array TYPED = ['name' => 'Анна', 'phone' => '89991234567'];

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        self::service(Dollars::class)->open = true;
        self::service(Counters::class)->points = [new PickupPoint('center', 'Ленина, 1')];
        self::service(Till::class)->ready = true;
        $this->client->setServerParameter('REMOTE_ADDR', '192.0.2.'.random_int(1, 254));
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ONLINE => '1', ShopSettings::BALANCE => '1'] + self::MAIL);
        $this->buyer = $this->record('79990000021', 'anna@example.test');
        $this->fund($this->buyer, '1000');
        $this->client->loginUser($this->buyer);
        $mug = $this->product($this->category('Кружки'), 'Кружка', null, ['250 мл' => '900']);
        $this->post(self::CART, ['product' => (string) $mug->getId(), 'variant' => (string) $mug->getVariants()[0]->getId(), 'quantity' => '1']);
    }

    #[Group('ACMS-BAL-0018')]
    #[Group('ACMS-SHOP-0288')]
    #[Group('ACMS-US-0108')]
    public function testOrderIsPaidByTheBalanceOfItsCurrencyAndReturnsThere(): void
    {
        self::assertStringNotContainsString('value="balance"', $this->arrive(self::CART)->html(), 'rubles pay for no order in dollars');

        $this->dollars('100');
        self::assertStringContainsString(self::phrase('shop.payment.balance_left', ['sum' => Money::precise('100', Dollars::CURRENCY)]), $this->arrive(self::CART)->text());

        $this->post(self::ORDER, [...self::TYPED, 'payment' => 'balance']);
        $order = $this->order();
        self::assertSame([true, '90.00', Dollars::CURRENCY], [$order->isPaid(), $order->getFromBalance(), $order->getCurrency()]);
        $this->holds('1000.00', '10.00');

        self::assertNotInstanceOf(Refusal::class, self::service(Orders::class)->stage($order, OrderStatus::Cancelled));
        $this->holds('1000.00', '100.00');
    }

    #[Group('ACMS-BAL-0018')]
    #[Group('ACMS-SHOP-0295')]
    #[Group('ACMS-SHOP-0300')]
    #[Group('ACMS-SHOP-0301')]
    #[Group('ACMS-US-0108')]
    public function testLatePaymentInRublesIsCreditedByItsSumInTheCurrencyOfTheOrder(): void
    {
        $this->dollars('40');
        $this->post(self::ORDER, [...self::TYPED, 'payment' => 'online.card', 'online' => ['balance' => '40.00']]);
        $order = $this->order();
        $payment = $this->billed($order);
        self::assertSame(['40.00', '50.00', '500.00'], [$order->getFromBalance(), $order->getDue(), $payment->getAmount()]);
        $this->holds('1000.00', '0.00');

        self::assertTrue(self::service(Settlement::class)->lapse($order));
        $this->holds('1000.00', '40.00');

        self::service(Till::class)->manual = true;
        self::confirm($payment, 'till-1');
        $this->holds('1000.00', '90.00');
        $notices = array_filter($this->em->getRepository(Notice::class)->findAll(), static fn (Notice $notice): bool => str_contains($notice->getEvent(), 'payment_received'));
        self::assertCount(1, $notices);
        $letter = array_first($notices)->getBody();
        foreach (['50', '90'] as $sum) {
            self::assertStringContainsString(self::phrase(Money::precise($sum, Dollars::CURRENCY)), $letter);
        }
    }

    private function dollars(string $amount): void
    {
        self::service(Ledger::class)->record($this->reread($this->buyer), EntryKind::Adjustment, $amount, 'Opening balance', currency: Dollars::CURRENCY);
    }

    private function holds(string $rubles, string $dollars): void
    {
        $account = $this->account($this->buyer);
        self::assertSame([$rubles, $dollars], [$account->getBalance(), $account->getBalance(Dollars::CURRENCY)]);
    }

    private function order(): Order
    {
        return $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
    }
}
