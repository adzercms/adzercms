<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Module;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Http\ConcurrentClient;
use AdzerCMS\Core\Module\Snapshot;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Clock\now;

final class SnapshotTest extends SchemaTestCase
{
    private const KEY = 'core.snapshot_test';
    private const MOMENT = '2026-10-16 10:00:00';
    private const RETRY = 60;

    private int $asked = 0;
    /** @var array<string, mixed>|Refusal */
    private array|Refusal $told = ['count' => 1];

    #[Group('ACMS-CORE-1400')]
    public function testThePageAsksWithoutASnapshotAndARefusalLeavesNone(): void
    {
        $snapshot = self::service(Snapshot::class);
        $this->told = $refusal = new Refusal(new TranslatableMessage('offline'));
        self::assertSame($refusal, $this->answer($snapshot));

        $this->told = ['count' => 1];
        self::assertSame(['count' => 1], $this->rows($snapshot), 'the next page asks again');
        self::assertSame(['count' => 1], $this->rows($snapshot));
        self::assertSame(2, $this->asked, 'a fresh snapshot answers by itself');

        $this->told = ['count' => 2];
        self::assertSame(['count' => 2], $this->rows($snapshot, rescan: true), 'the rescan goes past the snapshot');
    }

    #[Group('ACMS-CORE-1400')]
    #[Group('ACMS-CORE-1402')]
    public function testAnExpiredSnapshotAnswersWithItsMomentAndIsRenewedAfterThePage(): void
    {
        $clock = self::mockTime(self::MOMENT);
        $snapshot = self::service(Snapshot::class);
        $taken = now();
        $this->answer($snapshot);
        $clock->sleep(30 * 86400);
        $this->told = ['count' => 2];

        self::assertNull($snapshot->read(self::KEY));
        $answer = $this->answer($snapshot);
        self::assertEquals(['at' => $taken, 'rows' => ['count' => 1]], $answer);
        self::assertSame(1, $this->asked, 'the page does not wait');

        $snapshot->release();
        self::assertEquals(['at' => now(), 'rows' => ['count' => 2]], $this->answer($snapshot));
        $snapshot->release();
        self::assertSame(2, $this->asked);
    }

    #[Group('ACMS-CORE-1402')]
    public function testARenewalUnderWayAndARefusedOneAreNotRepeatedUntilTheirTerm(): void
    {
        $clock = self::mockTime(self::MOMENT);
        $snapshot = self::service(Snapshot::class);
        $this->answer($snapshot);
        $clock->sleep(Snapshot::LIFETIME);

        $beside = new Snapshot(self::service(CacheItemPoolInterface::class, 'cache.app'), self::service(ConcurrentClient::class));
        $snapshot->renew([self::KEY], function () use ($beside): array {
            ++$this->asked;
            self::assertSame(['count' => 1], $this->rows($beside));
            $beside->release();

            return [new Refusal(new TranslatableMessage('offline'))];
        });
        $snapshot->release();
        self::assertSame(2, $this->asked, 'another page asks nothing in the middle of the renewal');

        $this->told = ['count' => 2];
        self::assertSame(['count' => 1], $this->rows($snapshot), 'a refused renewal leaves the values');
        $snapshot->release();
        self::assertSame(2, $this->asked);

        $clock->sleep(self::RETRY);
        $this->rows($snapshot);
        $snapshot->release();
        self::assertSame(['count' => 2], $this->rows($snapshot));
    }

    #[Group('ACMS-CORE-1402')]
    public function testAFailedRenewalLeavesTheOthersOfItsPage(): void
    {
        $clock = self::mockTime(self::MOMENT);
        $snapshot = self::service(Snapshot::class);
        $snapshot->write(self::KEY, ['count' => 1]);
        $snapshot->write(self::KEY.'.beside', ['count' => 1]);
        $clock->sleep(Snapshot::LIFETIME);
        $snapshot->renew([self::KEY], static fn (): array => throw new \LogicException('failed'));
        $snapshot->renew([self::KEY.'.beside'], static fn (): array => [['count' => 2]]);

        try {
            $snapshot->release();
            self::fail('the failure is lost');
        } catch (\LogicException $failure) {
            self::assertSame('failed', $failure->getMessage());
        }

        self::assertSame([['count' => 1], ['count' => 2]], array_map(static fn (string $key): ?array => $snapshot->held($key)['rows'] ?? null, [self::KEY, self::KEY.'.beside']));
    }

    #[Group('ACMS-CORE-0033')]
    public function testTheSweepRemovesTheItemsPastTheirTerm(): void
    {
        $pool = self::service(CacheItemPoolInterface::class, 'cache.app');
        $files = static fn (): int => Finder::create()->files()->in(self::parameter('kernel.share_dir').'/pools/app')->count();
        $pool->save($pool->getItem(self::KEY)->set(true));
        $kept = $files();
        $pool->save($pool->getItem(self::KEY.'.past')->set(true)->expiresAfter(1));
        self::assertSame($kept + 1, $files());
        sleep(2);

        $sweep = self::command('adzercms:sweep');
        $sweep->execute([]);

        $sweep->assertCommandIsSuccessful();
        self::assertSame($kept, $files());
    }

    /** @return array{at: \DateTimeImmutable, rows: array<string, mixed>}|Refusal */
    private function answer(Snapshot $snapshot, bool $rescan = false): array|Refusal
    {
        $request = Request::create('/');
        $request->headers->add($rescan ? [Snapshot::RESCAN => '1'] : []);

        return $snapshot->answer(self::KEY, $request, function (): array|Refusal {
            ++$this->asked;

            return $this->told;
        });
    }

    /** @return array<string, mixed> */
    private function rows(Snapshot $snapshot, bool $rescan = false): array
    {
        $answer = $this->answer($snapshot, $rescan);

        return $answer instanceof Refusal ? self::fail('the snapshot is refused') : $answer['rows'];
    }
}
