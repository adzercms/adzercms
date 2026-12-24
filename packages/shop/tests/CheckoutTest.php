<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Balance\Repository\LedgerEntryRepository;
use AdzerCMS\Balance\Tests\Balances;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\AdvertisingConsent;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Account\Status;
use AdzerCMS\Core\Entity\Notice;
use AdzerCMS\Core\Repository\NoticeRepository;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Tests\Notice\Fixture\HouseAdvertiser;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Core\Ui\PublicForm;
use AdzerCMS\Payments\PaymentStatus;
use AdzerCMS\Payments\Tests\Fixture\Till;
use AdzerCMS\Shop\Cart;
use AdzerCMS\Shop\CartLine;
use AdzerCMS\Shop\Checkout;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderItem;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\OrderEntry;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\PickupPoint;
use AdzerCMS\Shop\Products;
use AdzerCMS\Shop\Receipt;
use AdzerCMS\Shop\ShopEvent;
use AdzerCMS\Shop\ShopSettings;
use AdzerCMS\Shop\Tests\Fixture\Counters;
use AdzerCMS\Shop\Total;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;

use function Symfony\Component\Translation\t;

final class CheckoutTest extends ShopTestCase
{
    use Balances;
    use Configuration;
    use Delivery;

    private const CART = '/shop/cart';
    private const ORDER = '/shop/order';
    private const FORM = 'form[action="/shop/order"]';

    private Product $mug;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mug = $this->product($this->category('Кружки'), 'Кружка', '450', ['250 мл' => '450.50']);
        self::counters()->points = [new PickupPoint('center', 'Ленина, 1', '10:00–20:00')];
        $this->client->setServerParameter('REMOTE_ADDR', '192.0.2.'.random_int(1, 254));
    }

    #[Group('ACMS-SHOP-0015')]
    #[Group('ACMS-SHOP-0016')]
    #[Group('ACMS-SHOP-0019')]
    #[Group('ACMS-US-0042')]
    public function testVisitorTakesOrderFromPointAndPaysOnReceipt(): void
    {
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->fill(2);

        $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '8 (999) 123-45-67', 'email' => 'Anna@Example.test', 'comment' => 'Позвонить']);

        $order = $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
        self::assertResponseRedirects(self::ORDER.'/'.$order->getKey(), 303);
        $page = $this->client->followRedirect();
        self::assertSame(self::phrase('shop.flash.ordered'), self::toast($page, 'success'));
        self::assertSame(self::phrase('shop.order.title', ['number' => $order->getId()]), $page->filter('h1')->text());
        self::assertSame([['Кружка250 мл', self::sum('450.50'), '2', self::sum('901')]], $page->filter('tbody tr')->each(static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => $cell->text())));
        self::assertSame(['Ленина, 1', self::phrase('shop.payment.receipt')], $page->filter('.info-value')->each(static fn (Crawler $value): string => $value->text()));

        self::assertSame(
            [OrderStatus::New, '79991234567', 'anna@example.test', Receipt::Pickup, 'center', 'Ленина, 1', null, null, '901.00', 'Позвонить'],
            [$order->getStatus(), $order->getPhone(), $order->getEmail(), $order->getReceipt(), $order->getPointKey(), $order->getPointAddress(), $order->getAddress(), $order->getDeliveryPrice(), $order->getTotal(), $order->getComment()],
        );
        self::assertSame(self::phrase('shop.cart.empty'), $this->arrive(self::CART)->filter('.empty-state')->text());
    }

    #[Group('ACMS-SHOP-0015')]
    #[Group('ACMS-SHOP-0320')]
    #[Group('ACMS-US-0042')]
    public function testOrderTakesTheSelectedLinesAndLeavesTheRestInTheCart(): void
    {
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->fill(1);
        $plate = $this->product($this->category('Тарелки'), 'Тарелка', '300');
        $this->post(self::CART, ['product' => (string) $plate->getId()]);
        $this->post('/shop/cart/line', ['selected' => '0']);
        $buyer = ['name' => 'Анна', 'phone' => '89991234567'];

        $page = $this->post(self::ORDER, $buyer);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([self::phrase('shop.refusal.unselected'), 'Анна'], [$page->filter('#order-payments .flash-warning')->text(), $page->filter('input[name="name"]')->attr('value')], 'the form keeps its input');

        $this->post('/shop/cart/line', ['line' => (string) $plate->getId(), 'quantity' => '1', 'selected' => '1']);
        $this->post(self::ORDER, $buyer);
        $order = $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
        self::assertSame(['300.00', ['Тарелка']], [$order->getTotal(), array_map(static fn (OrderItem $item): string => $item->getName(), $order->getItems())]);
        $left = $this->arrive(self::CART)->filter('tbody tr');
        self::assertSame(['Кружка', 0], [$left->filter('td a')->text(), $left->filter('[name="selected"][checked]')->count()]);
    }

    #[Group('ACMS-SHOP-0133')]
    #[Group('ACMS-US-0042')]
    public function testRepeatedFormLeadsToThePaymentOfItsOrder(): void
    {
        self::till()->ready = true;
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ONLINE => '1']);
        $this->fill(1);
        $form = $this->arrive(self::CART)->filter(self::FORM)->form();
        $page = $this->submitWith($form, ['name' => 'Анна', 'phone' => '12']);
        self::assertResponseStatusCodeSame(422);
        $form = $page->filter(self::FORM)->form();
        $typed = ['phone' => '89991234567', 'payment' => 'online.card'];

        $this->submitWith($form, $typed);
        $order = $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
        $payment = '/payment/'.$this->billed($order)->getNumber();
        self::assertResponseRedirects($payment, 303);

        $this->fill(1);
        $this->submitWith($form, $typed);
        self::assertResponseRedirects($payment, 303);
        self::assertSame(1, $this->em->getRepository(Order::class)->count());
        self::assertCount(1, $this->arrive(self::CART)->filter(self::FORM), 'the cart filled after the order stays');
    }

    #[Group('ACMS-SHOP-0132')]
    #[Group('ACMS-SHOP-0133')]
    public function testModuleTakesOrderOfItsOwnPositionPastTheCart(): void
    {
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->fill(1);
        $cart = self::service(Cart::class);
        $checkout = self::service(Checkout::class);

        $refusal = $cart->pick((int) $this->mug->getId(), null, '1');
        self::assertInstanceOf(Refusal::class, $refusal);
        self::assertSame(self::phrase('shop.refusal.choose'), self::phrase($refusal->reason));
        $line = $cart->pick((int) $this->mug->getId(), $this->mug->getVariants()[0]->getId(), '3');
        self::assertInstanceOf(CartLine::class, $line);

        $form = $checkout->form([$line], null);
        self::assertEquals([new Total(t('shop.cart.goods', ['count' => 3]), '1351.50'), new Total(t('shop.cart.total'), '1351.50')], $form['totals']);
        $request = Request::create('/', 'POST', ['name' => 'Анна', 'phone' => '89991234567', 'key' => $form['key']]);
        $order = $checkout->take($request, null, [$line]);
        self::assertInstanceOf(Order::class, $order);
        self::assertSame([[3, '450.50']], array_map(static fn (OrderItem $item): array => [$item->getQuantity(), $item->getPrice()], $order->getItems()));

        $repeated = $checkout->take($request, null, [$line]);
        self::assertInstanceOf(Order::class, $repeated);
        self::assertSame([$order->getId(), 1], [$repeated->getId(), $this->em->getRepository(Order::class)->count()], 'two forms sent at once give one order');
        self::assertSame('1', $this->arrive(self::CART)->filter('input[name="quantity"]')->attr('value'), 'the cart keeps its own');
    }

    #[Group('ACMS-SHOP-0012')]
    #[Group('ACMS-US-0042')]
    public function testDeliveryNeedsAddressAndAddsItsPrice(): void
    {
        $this->configure([ShopSettings::DELIVERY => '1', ShopSettings::DELIVERY_PRICE => '300', ShopSettings::ON_RECEIPT => '1']);
        $this->fill(1);

        $page = $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '89991234567']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(self::phrase('shop.refusal.address', ['limit' => Order::ADDRESS]), $page->filter('.field-refusal')->text());
        self::assertSame('Анна', $page->filter('input[name="name"]')->attr('value'));
        self::assertSame(self::sum('750.50'), $page->filter('tfoot tr')->last()->filter('th')->eq(1)->text());

        $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '89991234567', 'address' => 'Мира, 5, кв. 7']);
        $order = $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
        self::assertSame([Receipt::Delivery, 'Мира, 5, кв. 7', '300.00', '750.50'], [$order->getReceipt(), $order->getAddress(), $order->getDeliveryPrice(), $order->getTotal()]);
    }

    #[Group('ACMS-SHOP-0178')]
    public function testItemsOfAnOrderGiveTheirProductsStillShownInTheShop(): void
    {
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1']);
        $category = $this->category('Тарелки');
        $plate = $this->product($category, 'Тарелка', '300');
        $this->fill(1);
        $this->post('/shop/cart', ['product' => (string) $plate->getId()]);
        $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '89991234567']);
        $items = ($this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken'))->getItems();
        self::assertCount(2, $items);

        $plate = $this->reread($plate);
        $plate->change($plate->getCategory(), 'Тарелка', null, false);
        $this->em->flush();

        $products = self::service(Products::class);
        self::assertSame([$this->mug->getId()], array_keys($products->ofItems($items)));
        self::assertSame([], $products->ofItems([]));
    }

    /** @param array<string, string> $fields */
    #[Group('ACMS-SHOP-0013')]
    #[Group('ACMS-SHOP-0015')]
    #[Group('ACMS-US-0042')]
    #[DataProvider('refusedFields')]
    public function testRefusalStandsBesideItsField(array $fields, string $field, string $reason): void
    {
        self::counters()->points[] = new PickupPoint('north', 'Северная, 9');
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->fill(1);

        $page = $this->post(self::ORDER, $fields + ['name' => 'Анна', 'phone' => '89991234567', 'point' => 'north']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([self::phrase($reason, ['limit' => Order::NAME])], $page->filter('.field-refusal')->each(static fn (Crawler $refusal): string => $refusal->text()));
        $input = $page->filter(\sprintf('[name="%s"]', $field))->first();
        self::assertCount(1, ($input->closest('fieldset') ?? $input->closest('label') ?? self::fail('the field stands in a label'))->filter('.field-refusal'));
        self::assertSame(0, $this->em->getRepository(Order::class)->count());
    }

    /** @return iterable<string, array{array<string, string>, string, string}> */
    public static function refusedFields(): iterable
    {
        yield 'without name' => [['name' => ' '], 'name', 'shop.refusal.buyer'];
        yield 'unknown phone' => [['phone' => '12'], 'phone', 'shop.refusal.phone'];
        yield 'unknown email' => [['email' => 'anna@'], 'email', 'shop.refusal.email'];
        yield 'point outside' => [['point' => 'south'], 'point', 'shop.refusal.point'];
    }

    #[Group('ACMS-SHOP-0014')]
    #[Group('ACMS-US-0042')]
    public function testShopWithoutWaysNamesReason(): void
    {
        $this->fill(1);
        self::assertSame(self::phrase('shop.refusal.no_receipt'), $this->arrive(self::CART)->filter('.flash-warning')->text());

        $this->configure([ShopSettings::PICKUP => '1']);
        self::assertSame(self::phrase('shop.refusal.no_payment'), $this->arrive(self::CART)->filter('.flash-warning')->text());

        $page = $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '89991234567']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(self::phrase('shop.refusal.no_payment'), $page->filter('.flash-warning')->text());
        self::assertSame(0, $this->em->getRepository(Order::class)->count());
    }

    #[Group('ACMS-SHOP-0015')]
    #[Group('ACMS-US-0042')]
    public function testTrapLooksTakenAndFrequentOrdersAreRefused(): void
    {
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->fill(1);
        $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '89991234567', 'website' => 'spam']);
        self::assertResponseRedirects('/shop', 303);
        self::assertSame(self::phrase('shop.flash.ordered'), self::toast($this->client->followRedirect(), 'success'));
        self::assertSame(0, $this->em->getRepository(Order::class)->count());

        foreach (range(1, PublicForm::LIMIT) as $ignored) {
            $this->fill(1);
            $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '89991234567']);
        }
        $this->fill(1);
        $page = $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '89991234567']);
        self::assertSame(self::phrase('core.form.often'), $page->filter('.flash-error')->text());
        self::assertSame(PublicForm::LIMIT, $this->em->getRepository(Order::class)->count());
    }

    #[Group('ACMS-SHOP-0019')]
    public function testOrderPageOpensOnlyByItsKey(): void
    {
        $this->client->request('GET', self::ORDER.'/'.str_repeat('a', Order::KEY));

        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-SHOP-0017')]
    #[Group('ACMS-SHOP-0018')]
    #[Group('ACMS-SHOP-0033')]
    #[Group('ACMS-US-0042')]
    public function testVisitorPaysOnlineRightAfterOrder(): void
    {
        $till = self::till();
        $till->ready = true;
        $this->configure([ShopSettings::DELIVERY => '1', ShopSettings::DELIVERY_PRICE => '300', ShopSettings::ONLINE => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->fill(2);

        $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '89991234567', 'email' => 'anna@example.test', 'address' => 'Мира, 5', 'payment' => 'online.sbp']);

        $order = $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
        $payment = $this->billed($order);
        $page = 'http://localhost'.self::ORDER.'/'.$order->getKey();
        self::assertResponseRedirects('/payment/'.$payment->getNumber(), 303);
        $this->client->followRedirect();
        self::assertResponseRedirects(Till::PAGE.$payment->getNumber());
        self::assertSame(
            ['sbp', [['name' => 'Кружка, 250 мл', 'quantity' => 2, 'price' => '450.50', 'subject' => 'goods'], ['name' => self::phrase('shop.cart.delivery'), 'quantity' => 1, 'price' => '300.00', 'subject' => 'service']], '1201.00', self::phrase('shop.order.title', ['number' => $order->getId()]), '79991234567', 'anna@example.test', $page],
            [$payment->getMethod(), $payment->getItems(), $payment->getAmount(), $payment->getDescription(), $payment->getPhone(), $payment->getEmail(), $payment->getBack()],
        );
        self::assertSame([OrderStatus::AwaitingPayment, false], [$order->getStatus(), $order->isPaid()]);

        $till->outcome = PaymentStatus::Confirmed;
        $this->client->request('GET', '/payment/'.$payment->getNumber().'/return');
        self::assertResponseRedirects($page);
        $shown = $this->client->followRedirect();

        self::assertSame(['Мира, 5', self::phrase('shop.payment.online').', '.self::phrase('shop.order.paid')], $shown->filter('.info-value')->each(static fn (Crawler $value): string => $value->text()));
        self::assertCount(0, $shown->filter('form[action$="/pay"]'));
        $order = $this->reread($order);
        self::assertSame([OrderStatus::New, true], [$order->getStatus(), $order->isPaid()]);
    }

    #[Group('ACMS-SHOP-0020')]
    #[Group('ACMS-US-0042')]
    public function testNewOrderReachesActiveAdministratorsOnceTakenOrPaid(): void
    {
        $till = self::till();
        $till->ready = true;
        $this->configure(self::MAIL + [ShopSettings::PICKUP => '1', ShopSettings::ONLINE => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->record('79990000011', 'admin@site.test')->setRole(Role::Admin);
        $this->record('79990000012', 'archived@site.test')->setRole(Role::Admin)->setStatus(Status::Archived);
        $this->em->flush();

        $this->fill(1);
        $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '89991234567', 'payment' => 'receipt']);
        $this->fill(1);
        $this->post(self::ORDER, ['name' => 'Борис', 'phone' => '89991234568', 'payment' => 'online.card']);
        [$taken, $online] = $this->em->getRepository(Order::class)->findBy([], ['id' => 'ASC']);
        $awaiting = $this->announced();
        self::assertCount(1, $awaiting, 'an order awaiting payment reaches nobody');

        $payment = $this->billed($online);
        $till->outcome = PaymentStatus::Confirmed;
        $this->client->request('GET', '/payment/'.$payment->getNumber().'/return');

        $notices = $this->announced();
        self::assertSame(['admin@site.test', 'admin@site.test'], array_map(static fn (Notice $notice): string => $notice->getRecipient(), $notices));
        foreach (['Анна', '+7 999 123-45-67', 'Кружка, 250 мл', 'Ленина, 1', 'http://localhost/admin/shop/orders/'.$taken->getId()] as $field) {
            self::assertStringContainsString($field, $notices[0]->getBody());
        }
        self::assertStringContainsString('/admin/shop/orders/'.$online->getId(), $notices[1]->getBody());

        $message = self::service(Environment::class)->render(ShopEvent::NewOrder->template().'.txt.twig', ['order' => $taken]);
        self::assertStringContainsString('/admin/shop/orders/'.$taken->getId(), $message);
        foreach (['Анна', '79991234567', 'Ленина'] as $personal) {
            self::assertStringNotContainsString($personal, $message, 'a messenger or phone message carries no personal data of the buyer');
        }
    }

    #[Group('ACMS-SHOP-0019')]
    #[Group('ACMS-US-0042')]
    #[DataProvider('unsettled')]
    public function testUnpaidOrderPaysFromItsPage(PaymentStatus $outcome, bool $same): void
    {
        $till = self::till();
        $till->ready = true;
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ONLINE => '1']);
        $this->fill(1);
        $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '89991234567', 'payment' => 'online.card']);
        $order = $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
        $first = $this->billed($order);

        $till->outcome = $outcome;
        $this->client->request('GET', '/payment/'.$first->getNumber().'/return');
        $this->client->submit($this->client->followRedirect()->filter('form[action$="/pay"]')->form());

        $order = $this->reread($order);
        $payment = $this->billed($order);
        self::assertResponseRedirects('/payment/'.$payment->getNumber(), 303);
        self::assertSame([$same, 'card'], [$payment->getNumber() === $first->getNumber(), $payment->getMethod()]);
    }

    /** @return iterable<string, array{PaymentStatus, bool}> */
    public static function unsettled(): iterable
    {
        yield 'pending payment offers itself again' => [PaymentStatus::Pending, true];
        yield 'rejected payment gives way to a new one' => [PaymentStatus::Rejected, false];
    }

    /** @param list<string> $ways */
    #[Group('ACMS-SHOP-0014')]
    #[Group('ACMS-US-0042')]
    #[DataProvider('onlineWays')]
    public function testOnlineWaysNeedReadyAcquiringAndToggle(bool $ready, string $online, array $ways): void
    {
        self::till()->ready = $ready;
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ONLINE => $online, ShopSettings::ON_RECEIPT => '1']);
        $this->fill(1);

        self::assertSame($ways, $this->ways());
    }

    /** @return iterable<string, array{bool, string, list<string>}> */
    public static function onlineWays(): iterable
    {
        yield 'ready and on' => [true, '1', ['online.card', 'online.sbp', 'receipt']];
        yield 'not ready' => [false, '1', []];
        yield 'off' => [true, '0', []];
    }

    #[Group('ACMS-SHOP-0014')]
    #[Group('ACMS-US-0042')]
    public function testOnlineBelowFloorIsRefused(): void
    {
        $till = self::till();
        $till->ready = true;
        $till->floor = '1000';
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ONLINE => '1']);
        $this->fill(1);

        $page = $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '89991234567', 'payment' => 'online.card']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(self::phrase(t('shop.refusal.floor', ['floor' => Money::precise('1000')])), $page->filter('.field-refusal')->text());
        self::assertSame(0, $this->em->getRepository(Order::class)->count());
    }

    #[Group('ACMS-SHOP-0030')]
    #[Group('ACMS-SHOP-0017')]
    #[Group('ACMS-US-0042')]
    public function testSignedInBuyerPaysFromBalanceThatCoversTheOrder(): void
    {
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::BALANCE => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->fill(2);
        self::assertSame([], $this->ways(), 'a visitor pays on receipt only');
        self::assertSame(self::phrase('shop.refusal.balance'), $this->arrive(self::CART)->filter('form[action="'.self::ORDER.'"] a[href="/payment"]')->text());

        $buyer = $this->record('79990000021');
        $this->fund($buyer, '1000');
        $this->client->loginUser($buyer);
        $page = $this->arrive(self::CART);
        self::assertStringContainsString(self::phrase(t('shop.payment.balance_left', ['sum' => Money::precise('1000')])), $page->filter('form[action="'.self::ORDER.'"]')->text());

        $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '89991234567', 'payment' => 'balance']);

        $order = $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
        self::assertSame([OrderStatus::New, true, $buyer->getId()], [$order->getStatus(), $order->isPaid(), $order->getBuyer()?->getId()]);
        self::assertContains(self::phrase('shop.payment.balance').', '.self::phrase('shop.order.paid'), $this->client->followRedirect()->filter('.info-value')->each(static fn (Crawler $value): string => $value->text()));
        self::assertSame('99.00', $this->account($buyer)->getBalance());
        $entry = self::service(LedgerEntryRepository::class)->findOneBy(['kind' => OrderEntry::Purchase->key()]) ?? self::fail('the purchase is in the history');
        self::assertSame(['-901.00', self::phrase('shop.order.title', ['number' => $order->getId()])], [$entry->getAmount(), $entry->getDescription()]);

        $this->fill(2);
        self::assertSame([], $this->ways(), 'the rest of the balance does not cover the order');
    }

    #[Group('ACMS-SHOP-0030')]
    #[Group('ACMS-US-0042')]
    public function testShortageOfDeliveryIsRefusedWithWayToTopUp(): void
    {
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::DELIVERY => '1', ShopSettings::DELIVERY_PRICE => '300', ShopSettings::BALANCE => '1', ShopSettings::ON_RECEIPT => '1']);
        $buyer = $this->record('79990000021');
        $this->fund($buyer, '500');
        $this->client->loginUser($buyer);
        $this->fill(1);

        $page = $this->post(self::ORDER, ['name' => 'Анна', 'phone' => '89991234567', 'receipt' => 'delivery', 'address' => 'Мира, 5', 'payment' => 'balance']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(self::phrase(t('balance.refusal.short', ['sum' => Money::precise('250.50')])), $page->filter('.field-refusal a[href^="/payment?amount="]')->text());
        self::assertSame([0, '500.00'], [$this->em->getRepository(Order::class)->count(), $this->account($buyer)->getBalance()]);
    }

    #[Group('ACMS-SHOP-0014')]
    #[Group('ACMS-US-0042')]
    public function testShopPaidOnlyFromBalanceLeadsVisitorToIt(): void
    {
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::BALANCE => '1']);
        $this->fill(1);

        self::assertSame(self::phrase('shop.refusal.balance'), $this->arrive(self::CART)->filter('.flash-warning a[href="/payment"]')->text());
    }

    #[Group('ACMS-CORE-1307')]
    #[Group('ACMS-US-0105')]
    public function testSignedInBuyerAgreesToAdvertisingOnceByTheMarkOfTheOrder(): void
    {
        self::service(HouseAdvertiser::class)->subject = 'sales';
        $this->configure([ShopSettings::PICKUP => '1', ShopSettings::ON_RECEIPT => '1']);
        $mark = 'input[name="advertising"]';
        $this->fill(1);
        self::assertCount(0, $this->arrive(self::CART)->filter($mark), 'a visitor has no record to keep the consent');

        $buyer = $this->record('79990000021');
        $this->client->loginUser($buyer);
        $this->submitWith($this->arrive(self::CART)->filter(self::FORM)->form(), ['name' => 'Анна', 'phone' => '89991234567']);
        self::assertFalse(self::service(AdvertisingConsent::class)->given($buyer), 'an order without the mark gives no consent');

        $this->fill(1);
        $this->submitWith($this->arrive(self::CART)->filter(self::FORM)->form(), ['name' => 'Анна', 'phone' => '89991234567', 'advertising' => '1']);
        self::assertTrue(self::service(AdvertisingConsent::class)->given($buyer));
        $this->fill(1);
        self::assertCount(0, $this->arrive(self::CART)->filter($mark), 'the consent is given already');
    }

    /** @return list<string> */
    private function ways(): array
    {
        return $this->arrive(self::CART)->filter('input[name="payment"]')->each(static fn (Crawler $way): string => (string) $way->attr('value'));
    }

    private function fill(int $quantity): void
    {
        $this->post('/shop/cart', ['product' => (string) $this->mug->getId(), 'variant' => (string) $this->mug->getVariants()[0]->getId(), 'quantity' => (string) $quantity]);
        $this->client->followRedirect();
    }

    /** @return list<Notice> */
    private function announced(): array
    {
        return self::service(NoticeRepository::class)->findBy(['event' => ShopEvent::NewOrder->key()], ['id' => 'ASC']);
    }

    private static function counters(): Counters
    {
        return self::service(Counters::class);
    }

    private static function till(): Till
    {
        return self::service(Till::class);
    }

    private static function sum(string $amount): string
    {
        return self::phrase(Money::precise($amount));
    }
}
