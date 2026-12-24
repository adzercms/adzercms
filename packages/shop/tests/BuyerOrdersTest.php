<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\CabinetNoticeRepository;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Core\Ui\Money;
use AdzerCMS\Payments\PaymentStatus;
use AdzerCMS\Payments\Tests\Fixture\Till;
use AdzerCMS\Shop\Controller\Admin\OrderController;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Orders;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\Payment\OnReceiptWay;
use AdzerCMS\Shop\Receipt;
use AdzerCMS\Shop\ShopSettings;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;

use function Symfony\Component\Translation\t;

final class BuyerOrdersTest extends ShopTestCase
{
    use Configuration;
    use Delivery;

    private const LIST = '/cabinet/orders';
    private const HOME = '#latest-orders';
    private const EMAIL = 'anna@example.test';

    #[Group('ACMS-SHOP-0047')]
    #[Group('ACMS-US-0042')]
    public function testBuyerSeesOwnOrdersInTheCabinet(): void
    {
        $buyer = $this->record('79990000021');
        $first = $this->order($buyer);
        $second = $this->order($buyer);
        $this->order($this->record('79990000022'));
        $this->order(null);
        $this->client->loginUser($buyer);

        $page = $this->arrive(self::LIST);

        self::assertSame(self::phrase('shop.menu.orders'), trim($page->filter('a.nav-item[href="'.self::LIST.'"]')->text()));
        self::assertSame([(string) $second->getId(), (string) $first->getId()], self::firstCells($page));
        self::assertSame(
            ['/shop/order/'.$second->getKey(), '/shop/order/'.$first->getKey()],
            $page->filter('tbody tr')->each(static fn (Crawler $row): ?string => $row->attr('data-href')),
        );
    }

    #[Group('ACMS-SHOP-0345')]
    #[Group('ACMS-US-0042')]
    public function testHomeShowsTheLatestOrdersOfTheBuyer(): void
    {
        [$buyer, $other, $newcomer] = [$this->record('79990000021'), $this->record('79990000022'), $this->record('79990000023')];
        $mug = $this->product($this->category('Кружки'), 'Кружка', '450');
        $mug->show(str_repeat('a', 32).'.webp');
        $this->order($buyer);
        $gone = $this->order($buyer);
        $this->order($other);
        $paid = $this->sell($mug, 2, OrderStatus::Done, true, $buyer);
        $awaiting = $this->sell($mug, 1, OrderStatus::AwaitingPayment, false, $buyer);

        $this->client->loginUser($newcomer);
        $home = $this->arrive('/cabinet')->filter(self::HOME);
        self::assertStringContainsString(self::phrase('shop.orders.none'), $home->text());
        self::assertSame(['/shop'], $home->filter('a')->extract(['href']));

        $this->client->loginUser($this->reread($buyer));
        $home = $this->arrive('/cabinet')->filter(self::HOME);
        self::assertSame(['/shop/order/'.$awaiting->getKey(), '/shop/order/'.$paid->getKey(), '/shop/order/'.$gone->getKey()], $home->filter('.listing-title a')->extract(['href']));
        self::assertSame([1, 1, 0], $home->filter('.listing-cover')->each(static fn (Crawler $cover): int => $cover->filter('img')->count()));
        self::assertStringContainsString('Кружка × 2', $home->filter('.listing-row')->eq(1)->text());
        self::assertSame(['/shop/order/'.$awaiting->getKey()], $home->filter('.listing-side a')->extract(['href']), 'only the order waiting for its payment asks to pay');
        self::assertSame([self::LIST], $home->filter('.section-head a')->extract(['href']));
    }

    #[Group('ACMS-SHOP-0191')]
    #[TestWith([OrderStatus::New, true, true])]
    #[TestWith([OrderStatus::Done, false, true])]
    #[TestWith([OrderStatus::New, false, false])]
    #[TestWith([OrderStatus::Cancelled, true, false])]
    public function testProductIsPurchasedByAPaidOrDoneOrder(OrderStatus $status, bool $paid, bool $purchased): void
    {
        $shelf = $this->category('Посуда');
        [$mug, $plate] = [$this->product($shelf, 'Кружка', '450'), $this->product($shelf, 'Тарелка', '450')];
        [$buyer, $other] = [$this->record('79990000021'), $this->record('79990000022')];
        $this->sell($mug, 1, $status, $paid, $buyer);
        $orders = self::service(Orders::class);

        self::assertSame([$purchased, false, false], [$orders->purchased($buyer, $mug), $orders->purchased($buyer, $plate), $orders->purchased($other, $mug)]);
        self::assertSame([$purchased ? [$mug->getId()] : [], []], [$orders->purchasedProducts($buyer), $orders->purchasedProducts($other)]);
    }

    #[Group('ACMS-SHOP-0191')]
    public function testProductsOfTheLatestPurchaseComeFirst(): void
    {
        $shelf = $this->category('Посуда');
        [$mug, $plate] = [$this->product($shelf, 'Кружка', '450'), $this->product($shelf, 'Тарелка', '450')];
        $buyer = $this->record('79990000021');
        foreach ([$mug, $plate, $mug] as $product) {
            $this->sell($product, buyer: $buyer);
        }

        self::assertSame([$mug->getId(), $plate->getId()], self::service(Orders::class)->purchasedProducts($buyer));
    }

    #[Group('ACMS-SHOP-0182')]
    #[Group('ACMS-US-0042')]
    #[TestWith(['1', 200, 1])]
    #[TestWith(['0', 404, 0])]
    public function testOwnerLetsBuyersRegisterAndDeleteTheirRecords(string $allowed, int $status, int $deletion): void
    {
        $this->configure([...self::MAIL, ShopSettings::REGISTRATION => $allowed]);

        $this->client->request('GET', '/register');
        self::assertResponseStatusCodeSame($status);

        $this->client->loginUser($this->record('79990000021', self::EMAIL));
        self::assertCount($deletion, $this->arrive('/profile?tab=security')->filter('form[action="/profile/delete"]'));
    }

    #[Group('ACMS-SHOP-0015')]
    #[Group('ACMS-US-0042')]
    public function testCheckoutOpensWithContactsOfTheBuyer(): void
    {
        $this->configure([ShopSettings::DELIVERY => '1', ShopSettings::ON_RECEIPT => '1']);
        $mug = $this->product($this->category('Кружки'), 'Кружка', '450');
        $buyer = $this->record('79990000021', self::EMAIL)->setName('Иванова', 'Анна', null);
        $this->em->flush();
        $this->client->loginUser($buyer);
        $this->post('/shop/cart', ['product' => (string) $mug->getId()]);

        $form = $this->arrive('/shop/cart')->filter('form[action="/shop/order"]');

        self::assertSame(
            ['Анна Иванова', '+7 999 000-00-21', self::EMAIL],
            array_map(static fn (string $field): ?string => $form->filter('input[name="'.$field.'"]')->attr('value'), ['name', 'phone', 'email']),
        );
    }

    #[Group('ACMS-SHOP-0048')]
    #[Group('ACMS-US-0042')]
    #[TestWith([null])]
    #[TestWith(['ru'])]
    public function testBuyerGetsLetterOfEachStateInOwnLanguage(?string $language): void
    {
        $till = self::service(Till::class);
        $till->ready = true;
        $this->configure(self::MAIL + [ShopSettings::DELIVERY => '1', ShopSettings::ONLINE => '1']);
        $mug = $this->product($this->category('Кружки'), 'Кружка', '450');
        if (null !== $language) {
            $buyer = $this->record('79990000021')->setLanguage($language);
            $this->em->flush();
            $this->client->loginUser($buyer);
        }

        $this->post('/shop/cart', ['product' => (string) $mug->getId()]);
        $this->post('/shop/order', ['name' => 'Анна', 'phone' => '89991234567', 'email' => self::EMAIL, 'address' => 'Мира, 5', 'comment' => 'Позвонить', 'payment' => 'online.card']);
        $order = $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail('the order is taken');
        $taken = $this->told($order, 'shop.notice.taken', $language);
        self::assertStringContainsString(self::phrase('shop.order.deadline', ['at' => $order->getDeadline()], $language), $taken);
        self::assertStringContainsString('Кружка × 1', $taken);
        foreach (['Анна', '999', 'Мира', 'Позвонить'] as $typed) {
            self::assertStringNotContainsString($typed, str_replace($order->getKey(), '', $taken), 'a letter to an address typed by a visitor carries nothing else typed');
        }

        $till->outcome = PaymentStatus::Confirmed;
        $this->client->request('GET', '/payment/'.$this->billed($order)->getNumber().'/return');
        $this->told($order, 'shop.notice.paid', $language);

        $this->signInOwner();
        $this->owner?->setLanguage('ru');
        $this->em->flush();
        $this->post('/admin/shop/orders/'.$order->getId(), [OrderController::STATUS => OrderStatus::Cancelled->value]);
        self::assertStringContainsString(
            self::phrase(t('shop.notice.refund', ['sum' => Money::precise('450')]), locale: $language),
            $this->told($order, 'shop.notice.cancelled', $language),
        );
    }

    private function told(Order $order, string $title, ?string $language): string
    {
        $letter = $this->letter();
        $text = $this->letterText();
        $title = self::phrase($title, ['number' => $order->getId()], $language);
        self::assertSame([self::EMAIL, 'Village network: '.$title], [$letter->getTo()[0]->getAddress(), $letter->getSubject()]);
        self::assertSame($title, explode("\n", $text, 2)[0]);
        self::assertStringEndsWith('http://localhost/shop/order/'.$order->getKey(), $text);
        $kept = self::service(CabinetNoticeRepository::class)->findOneBy(['user' => $order->getBuyer()], ['id' => 'DESC']);
        self::assertSame(null === $language ? null : $title, $kept?->getTitle(), 'the account of a signed-in buyer keeps the letter');

        return $text;
    }

    private function order(?User $buyer): Order
    {
        $order = new Order('Анна', '79991234567', null, Receipt::Pickup, 'center', 'Ленина, 1', null, null, OnReceiptWay::KEY, null, '450.00', $buyer);
        $order->hold(null, 'Кружка', null, '450.00', 1);
        $this->em->persist($order);
        $this->em->flush();

        return $order;
    }
}
