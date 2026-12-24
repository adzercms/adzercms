<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Tests;

use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Opotopo\Command\EventsCommand;
use AdzerCMS\Opotopo\OpotopoSettings;
use AdzerCMS\Opotopo\Order\Connection;
use AdzerCMS\Opotopo\Order\Deliveries;
use AdzerCMS\Opotopo\Order\EventDigest;
use AdzerCMS\Opotopo\Order\Events;
use AdzerCMS\Opotopo\SellerClient;
use AdzerCMS\Opotopo\Tests\Fixture\OrderBook;
use AdzerCMS\Support\DigestLine;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Lock\LockFactory;

final class EventsTest extends SchemaTestCase
{
    use Accounts;
    use Marketplace;

    private const FIRST = '0199a000-0000-7000-8000-00000000f001';
    private const SECOND = '0199a000-0000-7000-8000-00000000f002';
    private const PURCHASE = '0199a000-0000-7000-8000-00000000b001';
    private const ORDER = '0199a000-0000-7000-8000-00000000e001';
    private const CREATED = 'order.purchase.created';
    private const REVOKED = 'order.purchase.revoked';
    private const STATUS = 'order.fulfillment.status.changed';

    protected function setUp(): void
    {
        parent::setUp();
        $this->connect();
    }

    #[Group('ACMS-US-0106')]
    #[Group('ACMS-OTO-0014')]
    #[Group('ACMS-OTO-0015')]
    #[Group('ACMS-OTO-0016')]
    public function testSiteSubscribesItselfAndPassesEachSignedEventToTheModulesOnce(): void
    {
        self::assertSame(Response::HTTP_NOT_FOUND, $this->deliver('msg_0', self::STATUS, [], self::signature('ep')));

        $this->keep();
        $this->keep();

        self::assertCount(1, $this->webhooks);
        self::assertSame(['http://localhost/webhook/opotopo'], array_column($this->webhooks, 'url'));

        $this->place(self::FIRST, 'PENDING');
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->deliver('msg_1', self::CREATED, self::purchase(self::FIRST), self::signature('alien')));
        self::assertSame([], self::book()->heard);

        self::assertSame(Response::HTTP_NO_CONTENT, $this->deliver('msg_1', self::CREATED, self::purchase(self::FIRST)));
        self::assertSame(Response::HTTP_NO_CONTENT, $this->deliver('msg_1', self::CREATED, self::purchase(self::FIRST)));
        $this->place(self::FIRST, 'SHIPPED');
        self::assertSame(Response::HTTP_NO_CONTENT, $this->deliver('msg_2', self::STATUS, self::transition(self::FIRST, 'PENDING')));
        self::assertSame(Response::HTTP_NO_CONTENT, $this->deliver('msg_3', self::REVOKED, self::revocation()));

        self::assertSame([self::FIRST.' PENDING', self::FIRST.' SHIPPED', 'revoked '.self::PURCHASE], self::book()->heard);
    }

    #[Group('ACMS-US-0106')]
    #[Group('ACMS-OTO-0015')]
    public function testEventComesAgainAfterTheMarketplaceWasUnavailable(): void
    {
        $this->keep();
        $this->place(self::FIRST, 'PENDING');
        self::mockTime();
        $this->down = true;

        self::assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $this->deliver('msg_1', self::CREATED, self::purchase(self::FIRST)));
        $this->down = false;

        self::assertSame(Response::HTTP_NO_CONTENT, $this->deliver('msg_1', self::CREATED, self::purchase(self::FIRST)));
        self::assertSame([self::FIRST.' PENDING'], self::book()->heard);
    }

    #[Group('ACMS-US-0106')]
    #[Group('ACMS-OTO-0017')]
    public function testJobPassesTheMissedEventsWithoutTheDeliveredOnes(): void
    {
        $this->keep();
        $this->place(self::FIRST, 'RECEIVED');
        $this->place(self::SECOND, 'PENDING');
        $this->deliver('msg_1', self::CREATED, self::purchase(self::FIRST));
        $this->happen('msg_1', self::CREATED, self::purchase(self::FIRST));
        $this->happen('msg_2', self::CREATED, self::purchase(self::SECOND));
        $this->happen('msg_3', self::REVOKED, self::revocation());
        $this->happen('msg_4', self::CREATED, self::purchase('0199a000-0000-7000-8000-00000000f404'));
        self::book()->heard = [];

        $this->keep();
        $this->keep();

        self::assertSame([self::SECOND.' PENDING', 'revoked '.self::PURCHASE], self::book()->heard);
    }

    #[Group('ACMS-US-0106')]
    #[Group('ACMS-OTO-0014')]
    #[Group('ACMS-OTO-0017')]
    public function testDisabledSubscriptionIsReplacedAndTheOrdersPlacedMeanwhileComeIn(): void
    {
        $this->keep();
        $dead = (string) array_key_first($this->webhooks);
        $this->webhooks[$dead]['disabled'] = true;
        $this->webhooks['ep_other'] = ['id' => 'ep_other', 'url' => 'https://other.example.test/hook', 'events' => [], 'disabled' => true];
        $this->place(self::FIRST, 'PENDING');
        $this->place(self::SECOND, 'CANCELLED');

        $this->keep();

        self::assertArrayNotHasKey($dead, $this->webhooks);
        self::assertSame(['https://other.example.test/hook', 'http://localhost/webhook/opotopo'], array_column($this->webhooks, 'url'));
        self::assertSame([self::FIRST.' PENDING', self::SECOND.' CANCELLED'], self::book()->heard);
        self::assertSame(Response::HTTP_NO_CONTENT, $this->deliver('msg_1', self::REVOKED, self::revocation()));
    }

    /** @param array<string, string> $reason */
    #[Group('ACMS-US-0106')]
    #[Group('ACMS-OTO-0018')]
    #[TestWith([true, 'opotopo.events.denied', []])]
    #[TestWith([false, 'opotopo.events.failure', ['reason' => 'SERVICE_UNAVAILABLE']])]
    public function testOwnerSeesWhyOrdersDontComeUntilTheyDo(bool $denied, string $message, array $reason): void
    {
        $this->admin();
        self::mockTime();
        $this->denied = $denied ? [self::FULFILLMENTS] : [];
        $this->down = !$denied;

        $job = self::command('adzercms:opotopo-events');
        self::assertSame(Command::FAILURE, $job->execute([]));

        $said = self::phrase($message, $reason);
        self::assertSame($said, trim($this->client->request('GET', '/admin/settings/modules/opotopo')->filter('.flash-error')->text()));
        self::assertEquals([new DigestLine($said, 'http://localhost/admin/settings/modules/opotopo')], self::service(EventDigest::class)->lines());

        $this->denied = [];
        $this->down = false;
        $this->keep();

        self::assertCount(1, $this->webhooks);
        self::assertCount(0, $this->client->request('GET', '/admin/settings/modules/opotopo')->filter('.flash-error'));
        self::assertSame([], self::service(EventDigest::class)->lines());
    }

    #[Group('ACMS-OTO-0016')]
    #[Group('ACMS-CORE-1239')]
    public function testNothingIsSubscribedWithoutModulesFollowingOrdersOrWithoutTheKey(): void
    {
        $unfollowed = new Events(self::service(Deliveries::class), []);
        $output = new BufferedOutput();
        $command = new EventsCommand(self::service(SellerClient::class), $unfollowed, self::service(Connection::class), self::service(LockFactory::class));

        self::assertSame(Command::SUCCESS, $command($output));
        self::assertStringContainsString('no module follows the orders', $output->fetch());

        $this->unconfigure(OpotopoSettings::KEY);
        $this->keep();

        self::assertSame([], $this->webhooks);
    }

    private function keep(): void
    {
        $job = self::command('adzercms:opotopo-events');
        self::assertSame(Command::SUCCESS, $job->execute([]), $job->getDisplay());
    }

    private function place(string $id, string $status): void
    {
        $this->fulfillments[$id] = ['id' => $id, 'orderId' => self::ORDER, 'status' => $status, 'createdAt' => gmdate(\DATE_ATOM, time() + 1), 'items' => []];
    }

    /** @param array<string, mixed> $data */
    private function happen(string $id, string $type, array $data): void
    {
        $this->events[] = ['id' => $id, 'type' => $type, 'timestamp' => gmdate(\DATE_ATOM, time() + 1), 'data' => $data];
    }

    /** @return array<string, mixed> */
    private static function purchase(string $fulfillment): array
    {
        return [
            'purchaseId' => self::PURCHASE, 'orderId' => self::ORDER, 'fulfillmentId' => $fulfillment,
            'advertisementId' => '0199a000-0000-7000-8000-00000000d001', 'quantity' => 1, 'amount' => 1500, 'delivery' => 'GOODS', 'purchasedAt' => '2026-12-24T10:00:00Z',
        ];
    }

    /** @return array<string, mixed> */
    private static function transition(string $fulfillment, string $status): array
    {
        return ['fulfillmentId' => $fulfillment, 'orderId' => self::ORDER, 'status' => $status, 'changedAt' => '2026-12-24T10:00:00Z'];
    }

    /** @return array<string, mixed> */
    private static function revocation(): array
    {
        return ['purchaseId' => self::PURCHASE, 'orderId' => self::ORDER, 'advertisementId' => '0199a000-0000-7000-8000-00000000d001', 'revokedAt' => '2026-12-24T10:00:00Z'];
    }

    private static function book(): OrderBook
    {
        return self::service(OrderBook::class);
    }
}
