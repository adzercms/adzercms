<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Timing;

use AdzerCMS\Core\Site\SiteWorker;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Timing\ServerTiming;
use AdzerCMS\Core\Timing\TimedQueries;
use AdzerCMS\Core\Timing\TimedTemplates;
use AdzerCMS\Core\Timing\Timings;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Contracts\Service\ResetInterface;

final class ServerTimingTest extends SchemaTestCase
{
    #[Group('ACMS-CORE-1389')]
    public function testAnswerNamesItsRouteAndTheSharesOfItsTime(): void
    {
        self::service(ResetInterface::class, 'services_resetter')->reset();
        $this->client->request('GET', '/worker.js');
        self::assertResponseIsSuccessful();

        $header = (string) $this->client->getResponse()->headers->get(ServerTiming::HEADER);
        self::assertStringEndsWith(', route;desc='.SiteWorker::ROUTE, $header);
        preg_match_all('/(\w+);dur=(\d+\.\d)/', $header, $metrics);
        $durations = array_map(floatval(...), array_combine($metrics[1], $metrics[2]));
        $total = $durations['total'];
        unset($durations['total']);

        self::assertEqualsCanonicalizing([TimedQueries::SHARE, TimedTemplates::SHARE], array_keys($durations));
        self::assertLessThanOrEqual($total, array_sum($durations));
    }

    #[Group('ACMS-CORE-1389')]
    public function testNestedShareIsNotCountedTwice(): void
    {
        $timings = new Timings();
        $started = hrtime(true);
        $timings->measure('outer', static function () use ($timings): void {
            usleep(1000);
            $timings->measure('inner', static fn () => usleep(5000));
            usleep(1000);
        });
        $passed = (hrtime(true) - $started) / 1e6;
        $shares = $timings->shares();

        self::assertGreaterThanOrEqual(5, $shares['inner']);
        self::assertGreaterThanOrEqual(2, $shares['outer']);
        self::assertLessThanOrEqual($passed, array_sum($shares));

        $timings->reset();
        self::assertSame([], $timings->shares());
    }

    #[Group('ACMS-CORE-1389')]
    public function testTheEndOfAShareLeavesTheOneOfItsNeighbourOpen(): void
    {
        $timings = new Timings();
        [$first, $second] = array_map(
            static fn (string $share): \Fiber => new \Fiber(static fn () => $timings->measure($share, static fn (): mixed => \Fiber::suspend())),
            ['first', 'second'],
        );
        $first->start();
        $second->start();
        $first->resume();
        usleep(5000);
        $second->resume();

        self::assertGreaterThanOrEqual(5, $timings->shares()['second']);
    }
}
