<?php

declare(strict_types=1);

namespace AdzerCMS\Stock\Tests;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Tests\Configuration;
use AdzerCMS\Shop\Entity\Category;
use AdzerCMS\Shop\Entity\Order;
use AdzerCMS\Shop\Entity\Product;
use AdzerCMS\Shop\OffersChanged;
use AdzerCMS\Shop\Orders;
use AdzerCMS\Shop\OrderStatus;
use AdzerCMS\Shop\Products;
use AdzerCMS\Shop\Receipt;
use AdzerCMS\Shop\Returned;
use AdzerCMS\Shop\Sale\Offer;
use AdzerCMS\Shop\Sale\Offers;
use AdzerCMS\Shop\Settlement;
use AdzerCMS\Shop\ShopSettings;
use AdzerCMS\Shop\Tests\ShopTestCase;
use AdzerCMS\Stock\Entity\Level;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class StockTest extends ShopTestCase
{
    use Configuration;

    private Category $mugs;

    /** @var list<list<string>> */
    private array $told = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure([ShopSettings::DELIVERY => '1', ShopSettings::ON_RECEIPT => '1']);
        $this->client->setServerParameter('REMOTE_ADDR', '192.0.2.'.random_int(1, 254));
        $this->mugs = $this->category('Mugs');
        self::service(EventDispatcherInterface::class, 'event_dispatcher')->addListener(OffersChanged::class, function (OffersChanged $event): void {
            $this->told[] = $event->keys;
        });
    }

    #[Group('ACMS-SHOP-0197')]
    #[Group('ACMS-SHOP-0202')]
    #[Group('ACMS-US-0093')]
    public function testFilterLeavesProductsThatCanBeBought(): void
    {
        $gone = $this->product($this->mugs, 'Sold out', '100');
        $this->stock($gone, 0);
        $this->stock($this->product($this->mugs, 'Left', '100', position: 2), 1);
        $this->product($this->mugs, 'Not counted', '100', position: 3);
        $varied = $this->product($this->mugs, 'Varied', null, ['S' => '100', 'L' => '200'], position: 4);
        $this->stock($varied, 0, 0);
        $this->stock($varied, 2, 1);

        self::assertSame(['Sold out', 'Left', 'Not counted', 'Varied'], $this->names('/shop'));
        self::assertSame(['Left', 'Not counted', 'Varied'], $this->names('/shop?stock=1'));
        self::assertSame([0, 1, null, 0, 2], array_map(static fn (Offer $offer): ?int => $offer->terms->left, array_merge(...self::service(Offers::class)->each(self::service(Products::class)->active()))));
        self::assertStringContainsString(self::phrase('stock.refusal.sold_out'), $this->arrive('/shop/'.$gone->getId())->filter('form[action="/shop/cart"]')->text());
    }

    #[Group('ACMS-SHOP-0198')]
    #[Group('ACMS-SHOP-0199')]
    #[Group('ACMS-SHOP-0200')]
    #[Group('ACMS-SHOP-0311')]
    #[Group('ACMS-US-0093')]
    public function testStockLimitsTheCartAndTheLastPieceGoesToOneOrder(): void
    {
        $mug = $this->product($this->mugs, 'Mug', '100');
        $plate = $this->product($this->mugs, 'Plate', '100', position: 2);
        $level = $this->stock($mug, 5);
        $last = $this->stock($plate, 1);
        $this->post('/shop/cart', ['product' => $mug->getId(), 'quantity' => '4']);
        $this->post('/shop/cart', ['product' => $plate->getId(), 'quantity' => '1']);
        $this->post('/shop/cart', ['product' => $mug->getId(), 'quantity' => '4']);
        self::assertSame('5', $this->arrive('/shop/cart')->filter('input[type="number"]')->attr('max'));

        $order = $this->order();
        self::assertSame([0, 0], $this->left($level, $last));

        $orders = self::service(Orders::class);
        $orders->stage($order, OrderStatus::Cancelled);
        self::assertSame([5, 1], $this->left($level, $last));
        self::assertSame(array_fill(0, 2, [(string) $mug->getId(), (string) $plate->getId()]), $this->told, 'both the order and its cancellation tell the counted positions');

        $this->em->getConnection()->executeStatement('UPDATE stock_level SET quantity = 0 WHERE id = ?', [$last->getId()]);
        self::assertTrue(self::service(Settlement::class)->pay($order, true));
        self::assertSame([0, -1], $this->left($level, $last), 'the money is received, the shortage is on record');

        $orders->stage($order, OrderStatus::Cancelled);
        self::assertSame([5, 0], $this->left($level, $last));
    }

    #[Group('ACMS-SHOP-0199')]
    #[Group('ACMS-US-0093')]
    public function testOwnerDoesNotResumeAnOrderWithoutStock(): void
    {
        $mug = $this->product($this->mugs, 'Mug', null, ['S' => '100']);
        $level = $this->stock($mug, 1, 0);
        $this->post('/shop/cart', ['product' => $mug->getId(), 'variant' => $mug->getVariants()[0]->getId()]);
        $order = $this->order();
        $orders = self::service(Orders::class);
        $orders->stage($order, OrderStatus::Cancelled);
        $this->em->getConnection()->executeStatement('UPDATE stock_level SET quantity = 0 WHERE id = ?', [$level->getId()]);

        $refusal = $orders->stage($order, OrderStatus::New);

        self::assertInstanceOf(Refusal::class, $refusal);
        self::assertStringStartsWith('Mug, S', self::phrase($refusal->reason));
        self::assertSame(OrderStatus::Cancelled, $order->getStatus());
    }

    #[Group('ACMS-SHOP-0148')]
    #[Group('ACMS-SHOP-0199')]
    #[Group('ACMS-SHOP-0200')]
    #[Group('ACMS-SHOP-0308')]
    #[Group('ACMS-SHOP-0309')]
    #[Group('ACMS-US-0106')]
    public function testOrderOfOpotopoTakesMoreThanIsLeftAndGivesBackWhatHasComeToTheSeller(): void
    {
        $purchase = '0199a000-0000-7000-8000-00000000b001';
        $mug = $this->product($this->mugs, 'Mug', '100');
        $level = $this->stock($mug, 1);
        $order = new Order('Anna', '79991234567', null, Receipt::Delivery, null, null, 'Lenina, 1', null, 'OPOTOPO', null, '300.00', fulfillmentId: '0199a000-0000-7000-8000-00000000f001');
        $order->hold($this->reread($mug), 'Mug', null, '100.00', 3, purchaseId: $purchase);
        $settlement = self::service(Settlement::class);

        $settlement->receive($order);
        self::assertSame([-2], $this->left($level));

        $settlement->follow($order, OrderStatus::New, [$purchase => new Returned(2, 1)]);
        $settlement->follow($order, OrderStatus::New, [$purchase => new Returned(2, 1)]);
        self::assertSame([-1], $this->left($level), 'the same state changes nothing');

        $settlement->follow($order, OrderStatus::Cancelled, [$purchase => new Returned(3, 1)]);
        self::assertSame([-1], $this->left($level), 'the money is back to the buyer, the goods are on the way');

        $settlement->follow($order, OrderStatus::Cancelled, [$purchase => new Returned(3, 2)]);
        self::assertSame([0], $this->left($level), 'one piece is lost on the way');
        self::assertSame(array_fill(0, 3, [(string) $mug->getId()]), $this->told);
    }

    #[Group('ACMS-SHOP-0200')]
    #[Group('ACMS-US-0093')]
    public function testCancellationReturnsNothingForAnOrderTakenBeforeCounting(): void
    {
        $mug = $this->product($this->mugs, 'Mug', '100');
        $this->post('/shop/cart', ['product' => $mug->getId(), 'quantity' => '4']);
        $order = $this->order();
        $level = $this->stock($mug, 5);

        self::service(Orders::class)->stage($order, OrderStatus::Cancelled);

        self::assertSame([5], $this->left($level));
    }

    #[Group('ACMS-SHOP-0197')]
    #[Group('ACMS-SHOP-0201')]
    #[Group('ACMS-US-0093')]
    public function testOwnerEditKeepsSalesMadeWhileThePageWasOpen(): void
    {
        $mug = $this->product($this->mugs, 'Mug', null, ['S' => '100', 'L' => '200']);
        $address = '/admin/shop/products/'.$mug->getId();
        $this->signInOwner();

        $former = $this->arrive($address)->filter('form[enctype]')->form();
        $refused = $this->submitWith($former, ['stock' => ['counted' => '1', 'quantity' => [0 => '7']]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('stock[quantity][1]', $refused->filter('.field-refusal')->closest('label')?->filter('input[type="number"]')->attr('name'));
        $this->submitWith($former, ['stock' => ['counted' => '1', 'quantity' => [0 => '7', 1 => '3']]]);
        $levels = $this->em->getRepository(Level::class)->findBy([], ['id' => 'ASC']);
        self::assertSame([7, 3], $this->left(...$levels));

        $form = $this->arrive($address)->filter('form[enctype]')->form();
        $this->em->getConnection()->executeStatement('UPDATE stock_level SET quantity = quantity - 2');
        $this->submitWith($form, ['name' => 'Cup', 'stock' => ['quantity' => [1 => '10']]]);
        self::assertResponseRedirects($address);
        self::assertSame([5, 8], $this->left(...$levels));

        $stale = $this->submitWith($former, ['stock' => ['counted' => '1', 'quantity' => [0 => '1', 1 => '1']]]);
        self::assertSame(self::phrase('core.form.stale'), trim($stale->filter('.flash-error')->text()));
        self::assertSame([5, 8], $this->left(...$levels), 'a form opened before the counting does not know the quantity');

        $form = $this->arrive($address)->filter('form[enctype]')->form();
        $form->remove('stock[counted]');
        $this->client->submit($form);
        self::assertSame(0, $this->em->getRepository(Level::class)->count());
    }

    private function stock(Product $product, int $quantity, ?int $variant = null): Level
    {
        $product = $this->em->find(Product::class, $product->getId()) ?? self::fail('the product is stored');
        $level = new Level($product, null === $variant ? null : $product->getVariants()[$variant], $quantity);
        $this->em->persist($level);
        $this->em->flush();

        return $level;
    }

    /** @return list<int> */
    private function left(Level ...$levels): array
    {
        return array_map(fn (Level $level): int => $this->reread($level)->getQuantity(), array_values($levels));
    }

    private function order(): Order
    {
        $this->post('/shop/order', ['name' => 'Anna', 'phone' => '89991234567', 'address' => 'Lenina, 1']);

        return $this->em->getRepository(Order::class)->findOneBy([]) ?? self::fail($this->client->getCrawler()->filter('main')->text());
    }

    /** @return list<string> */
    private function names(string $url): array
    {
        return $this->arrive($url)->filter('.offer-title')->each(static fn (Crawler $title): string => $title->text());
    }
}
