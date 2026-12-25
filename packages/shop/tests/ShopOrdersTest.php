<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Tests;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Repository\NoticeRepository;
use AdzerCMS\Core\Tests\Delivery;
use AdzerCMS\Opotopo\Tests\Marketplace;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\OrderItem;
use AdzerCMS\Shop\Orders;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\Popularity;
use AdzerCMS\Shop\Receipt;
use AdzerCMS\Shop\ShopEvent;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;

final class ShopOrdersTest extends ShopTestCase
{
    use Delivery;
    use Marketplace;

    private const SALE = '0199a000-0000-7000-8000-00000000f001';
    private const SECOND = '0199a000-0000-7000-8000-00000000b002';

    private Category $shelf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connect();
        $this->keep();
        $this->signInOwner();
        $this->shelf = $this->category('Shelf');
    }

    #[Group('ACMS-US-0106')]
    #[Group('ACMS-SHOP-0303')]
    #[Group('ACMS-SHOP-0304')]
    #[Group('ACMS-SHOP-0305')]
    #[Group('ACMS-SHOP-0306')]
    #[Group('ACMS-SHOP-0307')]
    public function testPaidOrderOfOpotopoBecomesAnOrderOfTheShop(): void
    {
        $this->configure(self::MAIL);
        $this->record('79990000011', 'admin@site.test')->setRole(Role::Admin);
        $cup = $this->product($this->shelf, 'Cup', '40');
        $shirt = $this->product($this->shelf, 'Shirt', null, ['S' => '100', 'M' => '200']);
        $medium = $shirt->getVariants()[1];
        $this->place(self::SALE, 'PENDING', [
            self::line('shop-'.$cup->getId(), 3, 100, ['title' => 'Cup on sale']),
            self::line('shop-'.$shirt->getId().'.'.$medium->getId(), 1, 200, ['id' => self::SECOND]),
            self::line('shop-999999', 1, 50, ['title' => 'Old mug']),
            self::line('shop-'.$cup->getId(), 2, 80, ['revokedAt' => '2026-12-24T10:00:00Z']),
            self::line('rent-1', 1, 700),
            self::line(null, 1, 700),
        ], [
            'recipientName' => 'Анна', 'recipientPhone' => '+79991234567', 'deliveryPostalCode' => '101000', 'deliveryAddressLine' => 'Ленина, 1',
            'deliveryComment' => 'Домофон 5', 'deliveryPrice' => 300, 'sellerInstallationAmount' => 150, 'availableActions' => ['DISPATCH', 'CANCEL'],
        ]);

        $this->hear('msg_1', self::CREATED, self::purchase(self::SALE));
        $this->hear('msg_2', self::CREATED, self::purchase(self::SALE));

        $order = $this->only();
        self::assertSame(
            [OrderStatus::New, true, 'OPOTOPO', 'Анна', '79991234567', null, Receipt::Delivery, '101000, Ленина, 1', 'Домофон 5', '300.00', '800.00'],
            [$order->getStatus(), $order->isPaid(), $order->getPayment(), $order->getName(), $order->getPhone(), $order->getEmail(), $order->getReceipt(), $order->getAddress(), $order->getComment(), $order->getDeliveryPrice(), $order->getTotal()],
        );
        self::assertSame([
            ['Cup', $cup->getId(), null, '33.33', 2],
            ['Cup', $cup->getId(), null, '33.34', 1],
            ['Shirt, M', $shirt->getId(), $medium->getId(), '200.00', 1],
            ['Old mug', null, null, '50.00', 1],
            [self::phrase('shop.listing.installation'), null, null, '150.00', 1],
        ], array_map(static fn (OrderItem $item): array => [$item->title(), $item->getProduct()?->getId(), $item->getChosen()?->getId(), $item->getPrice(), $item->getQuantity()], $order->getItems()));
        self::assertCount(1, self::service(NoticeRepository::class)->findBy(['event' => ShopEvent::NewOrder->key()]));

        self::assertStringContainsString('OPOTOPO', $this->arrive('/admin/shop/orders')->filter('.clickable-row')->text());
        $page = $this->arrive('/admin/shop/orders/'.$order->getId());
        self::assertCount(0, $page->filter('select[name="status"]'));
        self::assertCount(1, $page->filter('a[href="'.self::phrase('opotopo.fulfillment.address', ['id' => self::SALE]).'"]'));
        self::assertSame(
            ['/admin/opotopo/orders/'.self::SALE.'/dispatch', '/admin/opotopo/orders/'.self::SALE.'/cancel'],
            $page->filter('button[hx-target="#record"]')->extract(['hx-get']),
        );
    }

    /** @param array<string, string|int> $details */
    #[Group('ACMS-US-0106')]
    #[Group('ACMS-SHOP-0303')]
    #[Group('ACMS-SHOP-0304')]
    #[Group('ACMS-SHOP-0305')]
    #[TestWith(['SELLER_PICKUP', ['pickupLocationName' => 'Склад', 'pickupAddressLine' => 'Мира, 2'], Receipt::Pickup, 'Склад, Мира, 2'])]
    #[TestWith(['CARRIER_POINT', ['tariffCarrierName' => 'СДЭК', 'carrierPointCity' => 'Тверь', 'carrierPointName' => 'Пункт 7', 'carrierPointAddressLine' => 'Мира, 2', 'deliveryPrice' => 500], Receipt::Delivery, 'СДЭК, Тверь, Пункт 7, Мира, 2'])]
    #[TestWith(['FILE', [], Receipt::None, null])]
    public function testOwnerSeesHowTheBuyerGetsTheGoods(string $method, array $details, Receipt $receipt, ?string $place): void
    {
        $guide = $this->product($this->shelf, 'Guide', null, ['PDF' => '90', 'DWG' => '120']);
        $this->place(self::SALE, 'PENDING', [self::line('shop-'.$guide->getId(), 1, 120, ['variantName' => 'DWG'])], ['method' => $method] + $details);

        $this->hear('msg_1', self::CREATED, self::purchase(self::SALE));

        $order = $this->only();
        self::assertSame(
            [self::phrase('shop.listing.buyer'), $receipt, $place, null, '120.00', OrderStatus::New, 'Guide, DWG', $guide->getVariants()[1]->getId()],
            [$order->getName(), $order->getReceipt(), $order->getPointAddress() ?? $order->getAddress(), $order->getDeliveryPrice(), $order->getTotal(), $order->getStatus(), $order->getItems()[0]->title(), $order->getItems()[0]->getChosen()?->getId()],
        );
        self::assertCount(0, $this->arrive('/admin/shop/orders/'.$order->getId())->filter('a[href^="tel:"]'));
    }

    #[Group('ACMS-US-0106')]
    #[Group('ACMS-SHOP-0307')]
    #[TestWith(['SHIPPED', OrderStatus::InProgress])]
    #[TestWith(['READY_FOR_PICKUP', OrderStatus::InProgress])]
    #[TestWith(['DELIVERED', OrderStatus::InProgress])]
    #[TestWith(['RECEIVED', OrderStatus::Done])]
    #[TestWith(['CANCELLED', OrderStatus::Cancelled])]
    public function testStatusOfTheOrderFollowsOpotopoOnly(string $status, OrderStatus $expected): void
    {
        $lines = [self::line('shop-'.$this->product($this->shelf, 'Cup', '40')->getId(), 1, 40)];
        $this->place(self::SALE, 'CANCELLED', $lines);
        $this->hear('msg_1', self::STATUS, self::transition(self::SALE, 'CANCELLED'));
        self::assertSame(0, $this->em->getRepository(Order::class)->count(), 'an order cancelled before the shop has heard of it does not appear');

        $this->place(self::SALE, 'PENDING', $lines);
        $this->hear('msg_2', self::CREATED, self::purchase(self::SALE));
        $this->place(self::SALE, $status, $lines);
        $this->hear('msg_3', self::STATUS, self::transition(self::SALE, $status));

        $order = $this->only();
        self::assertSame([$expected, OrderStatus::Cancelled === $expected], [$order->getStatus(), $order->isRefunded()]);
        self::assertInstanceOf(Refusal::class, self::service(Orders::class)->stage($order, OrderStatus::New));
        self::assertSame($expected, $this->only()->getStatus());
    }

    #[Group('ACMS-US-0106')]
    #[Group('ACMS-SHOP-0191')]
    #[Group('ACMS-SHOP-0307')]
    #[Group('ACMS-SHOP-0308')]
    #[Group('ACMS-SHOP-0309')]
    public function testReturnedGoodsAreMarkedAndTheOrderWithoutGoodsIsCancelled(): void
    {
        $cup = $this->product($this->shelf, 'Cup', '40');
        $plate = $this->product($this->shelf, 'Plate', '70');
        $sold = static fn (int $refunded, int $restocked, int $revoked): array => [
            self::line('shop-'.$cup->getId(), 3, 100, ['returnedQuantity' => 3, 'refundedQuantity' => $refunded, 'restockedQuantity' => $restocked]),
            self::line('shop-'.$plate->getId(), 1, 70, ['id' => self::SECOND, 'refundedQuantity' => $revoked]),
        ];
        $back = fn (): array => $this->em->getConnection()->fetchAllNumeric('SELECT quantity, returned, restocked FROM shop_order_item ORDER BY id');
        $this->place(self::SALE, 'RECEIVED', $sold(0, 0, 0));
        $this->hear('msg_1', self::CREATED, self::purchase(self::SALE));
        self::assertEquals([[2, 0, 0], [1, 0, 0], [1, 0, 0]], $back(), 'a claim of the buyer is not a return yet');

        $this->place(self::SALE, 'RECEIVED', $sold(2, 1, 1));
        $this->hear('msg_2', self::REVOKED, self::revocation(self::SECOND));
        $this->hear('msg_3', self::RETURNED, self::claim(self::SALE));

        $order = $this->only();
        self::assertSame([OrderStatus::Done, '170.00'], [$order->getStatus(), $order->getTotal()]);
        self::assertEquals([[2, 2, 1], [1, 0, 0], [1, 1, 0]], $back());
        self::assertStringContainsString(self::phrase('shop.order.returned', ['quantity' => 2]), $this->arrive('/admin/shop/orders/'.$order->getId())->filter('table')->text());
        self::service(Popularity::class)->recount();
        self::assertEquals([[$cup->getId(), 1], [$plate->getId(), 0]], $this->em->getConnection()->fetchAllNumeric('SELECT id, sold FROM shop_product ORDER BY id'));

        $this->place(self::SALE, 'RECEIVED', $sold(3, 1, 1));
        $this->hear('msg_4', self::REVOKED, self::revocation());
        self::assertSame([OrderStatus::Cancelled, true], [$this->only()->getStatus(), $this->only()->isRefunded()]);

        $this->place(self::SALE, 'RECEIVED', $sold(3, 3, 1));
        $this->hear('msg_5', self::RETURNED, self::claim(self::SALE));
        self::assertEquals([[2, 2, 2], [1, 1, 1], [1, 1, 0]], $back());
    }

    /** @param array<string, mixed> $data */
    private function hear(string $id, string $type, array $data): void
    {
        self::assertSame(Response::HTTP_NO_CONTENT, $this->deliver($id, $type, $data));
    }

    private function only(): Order
    {
        $orders = $this->em->getRepository(Order::class)->findAll();
        self::assertCount(1, $orders);

        return $this->reread($orders[0]);
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return array<string, mixed>
     */
    private static function line(?string $sku, int $quantity, int $amount, array $details = []): array
    {
        return $details + ['id' => self::PURCHASE, 'sku' => $sku, 'title' => 'Listing', 'quantity' => $quantity, 'returnedQuantity' => 0, 'refundedQuantity' => 0, 'restockedQuantity' => 0, 'amount' => $amount];
    }
}
