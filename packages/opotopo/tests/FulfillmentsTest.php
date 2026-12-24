<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Tests;

use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\Back;
use AdzerCMS\Opotopo\Controller\FulfillmentController;
use AdzerCMS\Opotopo\Entity\Fulfillment;
use AdzerCMS\Opotopo\Order\Dispatch;
use AdzerCMS\Opotopo\Order\FulfillmentState;
use AdzerCMS\Opotopo\Tests\Fixture\OrderBook;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Response;

final class FulfillmentsTest extends SchemaTestCase
{
    use Accounts;
    use Browser;
    use Marketplace;

    private const SALE = '0199a000-0000-7000-8000-00000000f001';
    private const PAGE = '/admin/opotopo/orders/'.self::SALE;
    private const SECOND = '0199a000-0000-7000-8000-00000000b002';
    private const SHIPMENT = '0199a000-0000-7000-8000-000000005001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->connect();
        $this->keep();
        $this->admin();
    }

    #[Group('ACMS-US-0106')]
    #[Group('ACMS-OTO-0021')]
    #[Group('ACMS-OTO-0022')]
    #[Group('ACMS-OTO-0023')]
    #[Group('ACMS-OTO-0024')]
    public function testOrderOfTheOwnDeliveryLeavesWithItsTrackingNumber(): void
    {
        $this->sell('COURIER', ['DISPATCH'], ['trackingRequired' => true, 'dispatchDueAt' => '2026-12-26T15:00:00Z']);
        self::assertSame(1798297200, $this->kept()->getDueAt()?->getTimestamp());

        self::assertCount(1, $this->fragment(self::PAGE.'/dispatch')->filter('input[name="trackingNumber"][required]'));
        self::assertSame(self::phrase('opotopo.dispatch.untracked'), $this->refusal('dispatch', ['trackingNumber' => ' ']));
        self::assertSame([], $this->acts);

        $this->passes('dispatch', ['carrierName' => 'Почта России', 'trackingNumber' => '80084']);

        self::assertSame(['carrierName' => 'Почта России', 'trackingNumber' => '80084'], $this->acts[0]['body']);
        self::assertSame([FulfillmentState::Shipped, 'Почта России 80084', null], [$this->kept()->getState(), $this->kept()->getTracking(), $this->kept()->getDueAt()]);
        self::assertContains(self::SALE.' SHIPPED', self::service(OrderBook::class)->heard);
        self::assertSame('80084', $this->fragment(self::PAGE.'/dispatch')->filter('input[name="trackingNumber"]')->attr('value'));
    }

    #[Group('ACMS-US-0106')]
    #[Group('ACMS-OTO-0024')]
    public function testCarrierGetsThePackagesOfTheListingsOrTheMeasuredOnes(): void
    {
        $this->points = [['provider' => 'CDEK', 'externalId' => 'MSK7', 'name' => 'СДЭК', 'addressLine' => 'Мира, 2']];
        $this->sell('CARRIER_POINT', ['DISPATCH'], items: [
            ['id' => self::PURCHASE, 'title' => 'Cup', 'quantity' => 3],
            ['id' => self::SECOND, 'title' => 'Plate', 'variantName' => 'L', 'quantity' => 1],
        ]);

        $window = $this->fragment(self::PAGE.'/dispatch');
        self::assertSame(['', 'MSK7'], $window->filter('select[name="dropOffPointId"] option')->extract(['value']));
        self::assertSame(['3', '1'], $window->filter('input[name^="places[0][lines]"]')->extract(['value']));

        $measured = [Dispatch::PACKAGE => Dispatch::MEASURED, 'dropOffPointId' => 'MSK7'];
        $first = ['weight' => '1.5', 'length' => '30', 'width' => '20', 'height' => '10.2', 'lines' => [self::PURCHASE => '3', self::SECOND => '']];
        $second = ['weight' => '0.4', 'length' => '10', 'width' => '10', 'height' => '', 'lines' => [self::PURCHASE => '', self::SECOND => '1']];
        $longer = $this->post(self::PAGE.'/dispatch', $measured + ['places' => [$first], Dispatch::ADD => '1']);
        self::assertSame(['1.5', ''], $longer->filter('input[name$="[weight]"]')->extract(['value']));
        self::assertSame(self::phrase('opotopo.dispatch.unmeasured', ['number' => 2]), $this->refusal('dispatch', $measured + ['places' => [$first, $second]]));
        self::assertSame([], $this->acts);

        $this->passes('dispatch', $measured + ['places' => [$first, ['height' => '5'] + $second]]);

        self::assertSame(['dropOffPointId' => 'MSK7', 'places' => [
            ['parcel' => ['weightGrams' => 1500, 'lengthCm' => 30, 'widthCm' => 20, 'heightCm' => 11], 'lines' => [['lineId' => self::PURCHASE, 'quantity' => 3]]],
            ['parcel' => ['weightGrams' => 400, 'lengthCm' => 10, 'widthCm' => 10, 'heightCm' => 5], 'lines' => [['lineId' => self::SECOND, 'quantity' => 1]]],
        ]], $this->acts[0]['body']);

        $this->sell('CARRIER_POINT', ['DISPATCH']);
        $this->passes('dispatch', ['places' => [$first]]);
        self::assertSame([], $this->acts[1]['body'], 'the listings give the packages unless they are measured here');
    }

    #[Group('ACMS-US-0106')]
    #[Group('ACMS-OTO-0022')]
    public function testPickupIsHandedOverOnceOpotopoAcceptsTheCodeOfTheBuyer(): void
    {
        $this->sell('SELLER_PICKUP', ['DISPATCH', 'HAND_OVER']);

        $this->passes('dispatch');
        self::assertSame([[], FulfillmentState::Ready], [$this->acts[0]['body'], $this->kept()->getState()]);

        $this->actRefusals = ['hand-over' => 'Код не подошёл'];
        self::assertSame(self::phrase('opotopo.fulfillment.refused', ['reason' => 'Код не подошёл']), $this->refusal('hand-over', [FulfillmentController::CODE => '1111']));
        self::assertSame(['pickupCode' => '1111'], $this->acts[1]['body']);
        self::assertSame($this->client->getRequest()->getLocale(), $this->acts[1]['language']);

        $this->actRefusals = [];
        $this->passes('hand-over', [FulfillmentController::CODE => ' 2222 ']);
        self::assertSame([['pickupCode' => '2222'], FulfillmentState::Received], [$this->acts[2]['body'], $this->kept()->getState()]);
    }

    #[Group('ACMS-US-0106')]
    #[Group('ACMS-OTO-0022')]
    #[Group('ACMS-OTO-0023')]
    public function testCancelledOrderOffersNoActionsAnyMore(): void
    {
        $this->sell('COURIER', ['DISPATCH', 'CANCEL']);

        self::assertCount(1, $this->fragment(self::PAGE.'/cancel')->filter('form[data-confirm] textarea[required]'));
        $this->passes('cancel', [FulfillmentController::REASON => 'Out of stock']);

        self::assertSame(['reason' => 'Out of stock'], $this->acts[0]['body']);
        self::assertFalse($this->kept()->can('DISPATCH'));
        $this->fragment(self::PAGE.'/dispatch');
        self::assertSame('true', $this->client->getResponse()->headers->get('HX-Refresh'), 'an action gone on OPOTOPO refreshes the page');
    }

    #[Group('ACMS-US-0106')]
    #[Group('ACMS-OTO-0022')]
    public function testDocumentsOfTheShipmentOpenOrThePageTellsWhyNot(): void
    {
        $this->sell('CARRIER_DELIVERY', [], ['shipmentId' => self::SHIPMENT, 'trackingNumber' => '10/22']);
        $this->documents = [self::SHIPMENT.'/document?type=LABEL' => '%PDF-label'];

        $this->client->request('GET', self::PAGE.'/documents/LABEL');
        $response = $this->client->getResponse();
        self::assertSame(['%PDF-label', 'application/pdf'], [$response->getContent(), $response->headers->get('Content-Type')]);

        $this->client->request('GET', self::PAGE.'/documents/WAYBILL?'.http_build_query([Back::FIELD => '/admin/settings']));
        self::assertTrue($this->client->getResponse()->isRedirect('/admin/settings'));

        $this->client->request('GET', self::PAGE.'/documents/OTHER');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    #[Group('ACMS-US-0106')]
    #[Group('ACMS-OTO-0021')]
    public function testOrderWithoutGoodsOfTheModulesIsNotKept(): void
    {
        $this->place(self::SALE, 'PENDING');
        $this->deliver('msg_1', self::CREATED, self::purchase(self::SALE));

        self::assertNull($this->em->find(Fulfillment::class, self::SALE));
        $this->client->request('GET', self::PAGE.'/cancel');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /**
     * @param list<string>               $actions
     * @param array<string, mixed>       $details
     * @param list<array<string, mixed>> $items
     */
    private function sell(string $method, array $actions, array $details = [], array $items = [['id' => self::PURCHASE, 'title' => 'Cup', 'quantity' => 1]]): void
    {
        $this->place(self::SALE, 'PENDING', $items, ['method' => $method, 'availableActions' => $actions] + $details);
        self::assertSame(Response::HTTP_NO_CONTENT, $this->deliver('msg_'.$this->id(), self::CREATED, self::purchase(self::SALE)));
    }

    private function kept(): Fulfillment
    {
        $this->em->clear();

        return $this->em->find(Fulfillment::class, self::SALE) ?? self::fail('the order is not kept');
    }

    /** @param array<string, mixed> $fields */
    private function passes(string $action, array $fields = []): void
    {
        $this->post(self::PAGE.'/'.$action, $fields);
        self::assertSame('true', $this->client->getResponse()->headers->get('HX-Refresh'), (string) $this->client->getResponse()->getContent());
    }

    /** @param array<string, mixed> $fields */
    private function refusal(string $action, array $fields): string
    {
        $window = $this->post(self::PAGE.'/'.$action, $fields);
        self::assertResponseIsSuccessful();

        return trim($window->filter('.flash-error')->text());
    }
}
