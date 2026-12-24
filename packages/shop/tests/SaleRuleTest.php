<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Repository\NoticeRepository;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\Entity\Payment;
use AdzerCMS\Payments\ItemSubject;
use AdzerCMS\Payments\PaymentStatus;
use AdzerCMS\Payments\Tests\Fixture\Till;
use AdzerCMS\Shop\Controller\CheckoutController;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\OrderPaid;
use AdzerCMS\Shop\OrderRefused;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\OrderTaken;
use AdzerCMS\Shop\Payment\OnReceiptWay;
use AdzerCMS\Shop\PickupPoint;
use AdzerCMS\Shop\Receipt;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Shop\Sale\Offers;
use AdzerCMS\Shop\Sale\Terms;
use AdzerCMS\Shop\ShopEvent;
use AdzerCMS\Shop\ShopSettings;
use AdzerCMS\Shop\Tests\Fixture\Counters;
use AdzerCMS\Shop\Tests\Fixture\Ration;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Translation\StaticMessage;

final class SaleRuleTest extends ShopTestCase
{
    use Configuration;
    use Delivery;

    private const CART = '/shop/cart';
    private const ORDER = '/shop/order';
    private const BOUGHT = 'Already bought';
    private const BUYER = ['name' => 'Анна', 'phone' => '89991234567'];

    private Product $model;
    private Product $mug;

    protected function setUp(): void
    {
        parent::setUp();
        $goods = $this->category('Товары');
        $this->mug = $this->product($goods, 'Кружка', '300');
        $this->model = $this->product($goods, 'Модель', null, ['STL' => '1000', 'STEP' => '2500'], position: 2);
        self::service(Counters::class)->points = [new PickupPoint('center', 'Ленина, 1')];
        self::service(Till::class)->ready = true;
        $this->client->setServerParameter('REMOTE_ADDR', '192.0.2.'.random_int(1, 254));
    }

    #[Group('ACMS-SHOP-0104')]
    public function testRuleDecidesOnProductPageAndInCartForTheBuyer(): void
    {
        $rule = self::rule(Ration::SENIOR);
        $rule->terms = ['Модель, STL' => new Terms(refusal: self::bought()), 'Модель, STEP' => new Terms(limit: 1, price: '1500')];
        $buyer = $this->record('79990000021');
        $this->em->flush();
        $this->client->loginUser($buyer);

        $page = $this->arrive('/shop/'.$this->model->getId());
        self::assertSame([[['Модель, STL', 'Модель, STEP'], $buyer->getId()]], $rule->asked);
        self::assertSame(
            [[true, false, self::BOUGHT], [false, true, self::sum('1500')]],
            $page->filter('fieldset.choices label')->each(static fn (Crawler $choice): array => [
                null !== $choice->filter('input')->attr('disabled'),
                null !== $choice->filter('input')->attr('checked'),
                $choice->filter('.muted')->text(),
            ]),
        );
        self::assertSame(self::CART, $page->filter('fieldset.choices a')->attr('href'));
        self::assertCount(0, $page->filter('input[name="quantity"]'));

        $this->add($this->model, 1);
        $this->add($this->model, 1);
        self::assertSame(self::BOUGHT, self::toast($this->add($this->model, 0), 'error'));
        $row = $this->arrive(self::CART)->filter('tbody tr');
        self::assertSame([['STEP', '1']], $this->lines());
        self::assertSame([self::sum('1500'), self::sum('1500')], [$row->filter('td')->eq(1)->text(), $row->filter('td')->eq(3)->text()]);
        self::assertCount(0, $row->filter('input[type="number"]'));
    }

    #[Group('ACMS-SHOP-0008')]
    #[Group('ACMS-SHOP-0036')]
    #[Group('ACMS-US-0042')]
    public function testCatalogAndMarkupNameWhatIsNotSold(): void
    {
        $rule = self::rule(Ration::SENIOR);
        $rule->terms = ['Кружка' => new Terms(refusal: self::bought()), 'Модель, STL' => new Terms(refusal: self::bought())];

        $cards = $this->arrive('/shop')->filter('.offer-actions');
        self::assertSame([[['Кружка', 'Модель, STL', 'Модель, STEP'], null]], $rule->asked, 'a rule sees all the products of the page at once');
        self::assertSame([self::BOUGHT, self::phrase('shop.cart.choose')], $cards->each(static fn (Crawler $card): string => $card->text()));
        self::assertCount(0, $cards->filter('button'));

        $schema = json_decode($this->arrive('/shop/'.$this->model->getId())->filter('script[type="application/ld+json"]')->text(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(['https://schema.org/OutOfStock', 'https://schema.org/InStock'], array_column($schema['@graph'][0]['offers'], 'availability'));
    }

    #[Group('ACMS-SHOP-0104')]
    #[Group('ACMS-SHOP-0112')]
    public function testRefusedPositionStaysInCartWithReasonAndHoldsTheOrder(): void
    {
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->add($this->mug);
        $this->add($this->model, 0);
        $rule = self::rule(Ration::SENIOR);
        $rule->terms = ['Модель, STL' => new Terms(refusal: self::bought())];
        $rule->asked = [];

        $page = $this->arrive(self::CART);
        self::assertSame([[['Кружка', 'Модель, STL'], null]], array_values(array_unique($rule->asked, \SORT_REGULAR)), 'a rule sees all the positions of the cart at once');
        self::assertSame(self::BOUGHT, $page->filter('tbody tr')->last()->filter('.field-refusal a')->text());
        self::assertSame(self::sum('300'), $page->filter('tfoot th')->eq(1)->text());
        self::assertSame(self::phrase('shop.refusal.unsold'), $page->filter('.flash-warning')->text());

        $this->post(self::ORDER, self::BUYER);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em->getRepository(Order::class)->count());

        $this->client->submit($this->arrive(self::CART)->filter('tbody tr')->last()->filter('.row-actions form')->form());
        $this->client->followRedirect();
        $this->post(self::ORDER, self::BUYER);
        self::assertSame(1, $this->em->getRepository(Order::class)->count());
    }

    #[Group('ACMS-SHOP-0137')]
    #[Group('ACMS-US-0042')]
    public function testCartLineChangesItsVariantByTheRulesOfTheNewOne(): void
    {
        $this->add($this->model, 0);
        $this->add($this->mug);
        $rule = self::rule(Ration::SENIOR);
        $rule->terms = ['Модель, STEP' => new Terms(refusal: self::bought())];
        self::assertSame(self::BOUGHT, self::toast($this->vary('STEP', 2), 'error'));
        self::assertSame([['STL', '1'], ['', '1']], $this->lines());

        $rule->terms = [];
        $this->vary('STEP', 2);
        self::assertSame([['STEP', '2'], ['', '1']], $this->lines(), 'the line keeps its place');

        $this->add($this->model, 0);
        $this->vary('STEP', 3, 2);
        self::assertSame([['', '1'], ['STEP', '5']], $this->lines(), 'a line of the same variant takes the quantity');
    }

    #[Group('ACMS-SHOP-0112')]
    public function testDecisionsOfSeveralRulesAddUp(): void
    {
        self::rule(Ration::SENIOR)->terms = ['Кружка' => new Terms(limit: 5, price: '100')];
        self::rule(Ration::JUNIOR)->terms = ['Кружка' => new Terms(limit: 3, price: '50', refusal: self::bought(), delivered: false, subject: ItemSubject::Service, was: '60')];

        $terms = self::service(Offers::class)->of($this->mug)[0]->terms;

        self::assertEquals(new Terms(3, '100', self::bought(), false, ItemSubject::Service), $terms, 'the regular price goes with the price of its rule');
    }

    #[Group('ACMS-SHOP-0162')]
    public function testRulesDecideOnAListOfProductsAtOnce(): void
    {
        $rule = self::rule(Ration::SENIOR);
        $rule->terms = ['Модель, STL' => new Terms(refusal: self::bought())];

        $offers = self::service(Offers::class)->each([$this->model, $this->mug, $this->model]);

        self::assertSame([[['Модель, STL', 'Модель, STEP', 'Кружка'], null]], $rule->asked);
        self::assertSame(
            [$this->model->getId() => [['Модель, STL', self::BOUGHT], ['Модель, STEP', null]], $this->mug->getId() => [['Кружка', null]]],
            array_map(static fn (array $own): array => array_map(static fn (Offer $offer): array => [$offer->name(), null === $offer->terms->refusal ? null : self::phrase($offer->terms->refusal->reason)], $own), $offers),
        );
        self::assertSame([], self::service(Offers::class)->each([]));
    }

    #[Group('ACMS-SHOP-0046')]
    #[Group('ACMS-SHOP-0105')]
    #[Group('ACMS-SHOP-0020')]
    public function testOrderWithoutDeliveryIsHandedOverByPayment(): void
    {
        self::rule(Ration::SENIOR)->terms = ['Модель, STL' => new Terms(limit: 1, delivered: false, subject: ItemSubject::IntellectualActivity)];
        $this->configure(self::MAIL + [ShopSettings::ONLINE => '1']);
        $this->record('79990000011', 'admin@site.test')->setRole(Role::Admin);
        $this->em->flush();
        $told = [];
        $outer = $this->em->getConnection()->getTransactionNestingLevel();
        foreach ([OrderTaken::class, OrderPaid::class] as $event) {
            self::service(EventDispatcherInterface::class, 'event_dispatcher')->addListener($event, function (OrderTaken|OrderPaid $happened) use (&$told, $outer): void {
                $told[] = [$happened::class, $happened->order->isPaid(), $happened->order->getItems()[0]->getId() > 0, $this->em->getConnection()->getTransactionNestingLevel() > $outer];
            });
        }

        $this->add($this->model, 0);
        $form = $this->arrive(self::CART)->filter('form[action="'.self::ORDER.'"]');
        self::assertCount(0, $form->filter('[name="receipt"], [name="point"], [name="address"]'));
        self::assertNotNull($form->filter('[name="email"]')->attr('required'));

        $this->post(self::ORDER, self::BUYER + ['email' => 'anna@example.test', 'payment' => 'online.card']);
        $order = $this->taken();
        $item = $order->getItems()[0];
        self::assertSame([Receipt::None, OrderStatus::AwaitingPayment, $this->model->getVariants()[0]->getId()], [$order->getReceipt(), $order->getStatus(), $item->getChosen()?->getId()]);
        self::assertSame([['name' => 'Модель, STL', 'quantity' => 1, 'price' => '1000.00', 'subject' => 'intellectual_activity', 'settled' => true]], $this->billed($order)->getItems());

        $page = $this->pay($order);
        self::assertCount(1, $page->filter('.info-item'), 'the order page names the payment only');
        $order = $this->reread($order);
        self::assertSame([OrderStatus::Done, true], [$order->getStatus(), $order->isPaid()]);
        self::assertSame([[OrderTaken::class, false, true, true], [OrderPaid::class, true, true, true]], $told);
        self::assertCount(1, self::service(NoticeRepository::class)->findBy(['event' => ShopEvent::NewOrder->key()]), 'the owner learns about the sale');
    }

    #[Group('ACMS-SHOP-0103')]
    #[Group('ACMS-SHOP-0046')]
    public function testMixedCartNeedsEmailAndPaymentInAdvance(): void
    {
        self::rule(Ration::SENIOR)->terms = ['Модель, STL' => new Terms(delivered: false)];
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->add($this->mug);
        $this->add($this->model, 0);
        self::assertSame(self::phrase('shop.refusal.prepaid'), $this->arrive(self::CART)->filter('.flash-warning')->text());

        $this->configure([ShopSettings::ONLINE => '1']);
        $page = $this->post(self::ORDER, self::BUYER + ['payment' => 'online.card']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([self::phrase('shop.refusal.email_needed')], $page->filter('.field-refusal')->each(static fn (Crawler $refusal): string => $refusal->text()));
        self::assertSame(['online.card', 'online.sbp'], $page->filter('input[name="payment"]')->each(static fn (Crawler $way): ?string => $way->attr('value')));
        self::assertStringContainsString(self::phrase('shop.refusal.prepaid'), $page->filter('form[action="'.self::ORDER.'"]')->text());

        $this->post(self::ORDER, self::BUYER + ['email' => 'anna@example.test', 'payment' => 'online.card']);
        $order = $this->taken();
        self::assertSame([false, true], array_map(static fn (array $item): bool => $item['settled'] ?? false, $this->billed($order)->getItems()));
        $this->pay($order);
        self::assertSame([Receipt::Pickup, OrderStatus::New], [$order->getReceipt(), $this->reread($order)->getStatus()], 'the goods are still to be handed over');
    }

    #[Group('ACMS-SHOP-0148')]
    #[Group('ACMS-US-0042')]
    #[TestWith([OnReceiptWay::KEY])]
    #[TestWith(['online.card'])]
    public function testModuleRefusesTakenOrderWithReasonForTheBuyer(string $payment): void
    {
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1', ShopSettings::ONLINE => '1']);
        self::service(EventDispatcherInterface::class, 'event_dispatcher')->addListener(OrderTaken::class, static fn () => throw new OrderRefused(new Refusal(new StaticMessage('Sold out'))));
        $this->add($this->mug);

        $page = $this->post(self::ORDER, self::BUYER + ['payment' => $payment]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Sold out', $page->filter('.flash-error')->text());
        self::assertSame(self::BUYER['name'], $page->filter('[name="name"]')->attr('value'));
        self::assertCount(1, $page->filter('tbody tr'));
        self::assertSame([0, 0], [$this->em->getRepository(Order::class)->count(), $this->em->getRepository(Payment::class)->count()]);
    }

    #[Group('ACMS-SHOP-0105')]
    public function testWithdrawnVariantLeavesPositionWithoutReference(): void
    {
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->add($this->model, 0);
        $this->post(self::ORDER, self::BUYER);

        $model = $this->reread($this->model);
        $model->vary(null, [['id' => $model->getVariants()[1]->getId(), 'name' => 'STEP', 'price' => '2500']]);
        $this->em->flush();
        $this->em->clear();
        $item = $this->taken()->getItems()[0];

        self::assertSame([null, 'STL', 'Модель'], [$item->getChosen(), $item->getVariant(), $item->getProduct()?->getName()]);
    }

    private function add(Product $product, ?int $variant = null): Crawler
    {
        $this->post(self::CART, ['product' => (string) $product->getId()] + (null === $variant ? [] : ['variant' => (string) $product->getVariants()[$variant]->getId()]));

        return $this->client->followRedirect();
    }

    private function vary(string $variant, int $quantity, int $row = 0): Crawler
    {
        $line = $this->arrive(self::CART)->filter('tbody tr')->eq($row);
        $chosen = $line->filter('option')->reduce(static fn (Crawler $option): bool => $variant === $option->text());
        $this->submitWith($line->filter('.inline-change-form')->form(), ['variant' => $chosen->attr('value'), 'quantity' => (string) $quantity]);

        return $this->client->followRedirect();
    }

    /** @return list<array{string, ?string}> */
    private function lines(): array
    {
        return $this->arrive(self::CART)->filter('tbody tr')->each(static fn (Crawler $line): array => [
            $line->filter('option[selected]')->text(''),
            $line->filter('.inline-change-form input[name="quantity"]')->attr('value'),
        ]);
    }

    private function taken(): Order
    {
        return $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
    }

    private function pay(Order $order): Crawler
    {
        self::service(Till::class)->outcome = PaymentStatus::Confirmed;
        $this->client->request('GET', '/payment/'.$this->billed($order)->getNumber().'/return');

        return $this->client->followRedirect();
    }

    private static function bought(): Refusal
    {
        return new Refusal(new StaticMessage(self::BOUGHT), CheckoutController::CART);
    }

    /** @param Ration::* $id */
    private static function rule(string $id): Ration
    {
        return self::service(Ration::class, $id);
    }

    private static function sum(string $amount): string
    {
        return self::phrase(Money::precise($amount));
    }
}
