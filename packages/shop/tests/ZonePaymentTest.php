<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Contracts\Setting\Field;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Setting\Toggle;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\SplitHosts;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Acquiring\PaymentCallback;
use AdzerCMS\Payments\PaymentService;
use AdzerCMS\Payments\PaymentStatus;
use AdzerCMS\Payments\Repository\ClosingRepository;
use AdzerCMS\Payments\Tests\Fixture\Till;
use AdzerCMS\Shop\Controller\Admin\OrderController;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Orders;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\Payment\OnlineWay;
use AdzerCMS\Shop\PickupPoint;
use AdzerCMS\Shop\ShopSettings;
use AdzerCMS\Shop\Tests\Fixture\Counters;
use AdzerCMS\Shop\Tests\Stand\Dollars;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class ZonePaymentTest extends ShopTestCase
{
    use Configuration;
    use SplitHosts;

    private const string CART = self::ZONE.'/shop/cart';
    private const string ORDER = self::ZONE.'/shop/order';
    private const array TYPED = ['name' => 'Anna', 'phone' => '89991234567', 'address' => 'Baker St., 5', 'payment' => 'online.card'];

    #[Group('ACMS-SHOP-0018')]
    #[Group('ACMS-SHOP-0300')]
    #[Group('ACMS-SHOP-0333')]
    #[Group('ACMS-CORE-1320')]
    #[Group('ACMS-US-0108')]
    public function testBankChargesRublesByTheRateOfTheMomentThePaymentIsMade(): void
    {
        $this->choose(3, '80.1234', [ShopSettings::DELIVERY => Toggle::On->value, ShopSettings::DELIVERY_PRICE => '295']);
        self::assertSame(self::charge('21953.82'), $this->arrive(self::CART)->filter('input[value="online.card"]')->closest('label')?->filter('.muted')->text());

        self::service(Till::class)->floor = '21953.83';
        $refused = $this->post(self::ORDER, self::TYPED);
        self::assertSame(self::phrase('shop.refusal.floor', ['floor' => Money::precise('21953.83')], 'en'), $refused->filter('.field-refusal')->text());

        self::service(Till::class)->floor = '21953.82';
        $this->post(self::ORDER, self::TYPED);
        $order = $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
        $payment = $this->billed($order);
        self::assertSame(['274.00', '21953.82'], [$order->getTotal(), $payment->getAmount()]);
        self::assertSame([['Кружка, 250 мл', 3, '7211.11'], [self::phrase('shop.cart.delivery', locale: 'ru'), 1, '320.49']], self::lines($payment->getItems()));

        self::service(Dollars::class)->rate = '90';
        self::assertSame(self::charge('21953.82'), $this->shown($order), 'the payment made keeps its sum');
        self::service(PaymentService::class)->cancel($payment);
        self::assertSame(self::charge('24660'), $this->shown($order));
        $order = $this->reread($order);
        self::service(OnlineWay::class)->offer($order);
        $payment = $this->billed($order);
        self::assertSame('24660.00', $payment->getAmount());

        self::service(Dollars::class)->rate = null;
        $payment->markAdvance(true);
        $this->em->flush();
        self::service(PaymentService::class)->conclude(new PaymentCallback($payment->getNumber(), PaymentStatus::Confirmed));
        self::assertNull(self::service(Orders::class)->stage($this->reread($order), OrderStatus::Done));
        $closing = self::service(ClosingRepository::class)->findOneBy([]) ?? self::fail('the advance is closed');
        self::assertSame(['24660.00', self::lines($payment->getItems())], [$closing->getAmount(), self::lines($closing->getItems())]);

        $this->client->getCookieJar()->clear();
        $this->signInOwner();
        $this->post(self::CABINET.'/admin/shop/orders/'.$order->getId(), [OrderController::STATUS => OrderStatus::Cancelled->value]);
        self::assertSame(self::phrase('shop.flash.refunding', ['number' => $order->getId(), 'sum' => Money::precise('24660')]), self::toast($this->client->followRedirect(), 'success'));
    }

    #[Group('ACMS-SHOP-0300')]
    #[Group('ACMS-US-0108')]
    public function testCurrencyWithoutARateHasNoOnlinePayment(): void
    {
        self::service(Counters::class)->points = [new PickupPoint('center', 'Baker St., 221B')];
        $this->choose(1, null, [ShopSettings::PICKUP => Toggle::On->value]);

        self::assertSame([self::phrase('shop.refusal.online', locale: 'en')], $this->arrive(self::CART)->filter('.flash-warning')->each(static fn (Crawler $reason): string => trim($reason->text())));
    }

    /** @param array<string, string> $receipt */
    private function choose(int $quantity, ?string $rate, array $receipt): void
    {
        self::service(Till::class)->ready = true;
        self::service(Dollars::class)->open = true;
        self::service(Dollars::class)->rate = $rate;
        $this->configure([Language::NAME => 'ru', Field::key(Language::NAME, 'en') => 'en', ShopSettings::ONLINE => Toggle::On->value, ...$receipt]);
        $mug = $this->product($this->category('Кружки'), 'Кружка', null, ['250 мл' => '900']);
        $mug->translate(['en' => ['name' => 'Mug']]);
        $this->em->flush();
        $this->post(self::CART, ['product' => (string) $mug->getId(), 'variant' => (string) $mug->getVariants()[0]->getId(), 'quantity' => (string) $quantity]);
    }

    private function shown(Order $order): string
    {
        return $this->arrive(self::ORDER.'/'.$order->getKey())->filter('form[action$="/pay"] .muted')->text();
    }

    private static function charge(string $rubles): string
    {
        return self::phrase('shop.payment.charge', ['sum' => Money::precise($rubles)], 'en');
    }

    /**
     * @param list<array{name: string, quantity: int, price: string}> $items
     *
     * @return list<array{string, int, string}>
     */
    private static function lines(array $items): array
    {
        return array_map(static fn (array $item): array => [$item['name'], $item['quantity'], $item['price']], $items);
    }
}
