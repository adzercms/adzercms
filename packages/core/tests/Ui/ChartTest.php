<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui;

use AdzerCMS\Core\Ui\Chart;
use AdzerCMS\Core\Ui\ChartTone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\StaticMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

final class ChartTest extends TestCase
{
    private const string DAY = 'core.moment.day';

    /** @param list<float> $levels */
    #[Group('ACMS-UI-0231')]
    #[DataProvider('peaks')]
    public function testCeilingIsTheGivenOneOrARoundStepAboveThePeak(float $peak, ?float $ceiling, array $levels): void
    {
        $chart = self::chart(['sum' => [[0.0, $peak]]], $ceiling);

        self::assertSame([$levels, $levels[\count($levels) - 1]], [$chart->levels, $chart->ceiling]);
    }

    /** @return iterable<string, array{float, ?float, list<float>}> */
    public static function peaks(): iterable
    {
        yield 'nothing' => [0.0, null, [0.0, 1.0]];
        yield 'round step' => [125000.0, null, [0.0, 50000.0, 100000.0, 150000.0]];
        yield 'given ceiling' => [40.0, 100.0, [0.0, 25.0, 50.0, 75.0, 100.0]];
    }

    #[Group('ACMS-LOAD-0006')]
    #[Group('ACMS-LOAD-0007')]
    public function testLineBreaksOnAMissedPointAndItsValuesFollowTheMomentsOfAllLines(): void
    {
        $chart = self::chart(['disk' => [[1000.0, 1.0], [1100.0, 2.0], [1200.0, 3.0], [2000.0, 4.0]], 'ram' => [[1500.0, 5.0], [2000.0, 6.0]]]);

        self::assertSame([0.0, 0.1, 0.2, 0.5, 1.0], $chart->shares);
        self::assertCount(5, $chart->moments);
        self::assertSame([[1.0, 2.0, 3.0, null, 4.0], [null, null, null, 5.0, 6.0]], array_column($chart->lines, 'values'));
        self::assertSame([[[1000.0, 1.0], [1100.0, 2.0], [1200.0, 3.0]], [[2000.0, 4.0]]], $chart->lines[0]['segments']);
        self::assertCount(1, $chart->lines[1]['segments']);
        self::assertSame([[], []], array_column($chart->lines, 'amounts'));
    }

    #[Group('ACMS-UI-0151')]
    public function testPathGoesToTheCeilingAndTheOnlyPointOfASegmentIsAVisibleMark(): void
    {
        $chart = self::chart(['disk' => [[1000.0, 1.0], [1100.0, 2.0], [1200.0, 3.0], [2000.0, 5.0]]], 4.0);

        self::assertSame(['M0,90 60,60 120,30', 'M600,0 h0'], array_map($chart->path(...), $chart->lines[0]['segments']));
    }

    #[Group('ACMS-UI-0273')]
    public function testLineHasTheToneItNamesOrTheToneOfItsPlace(): void
    {
        $line = static fn (?ChartTone $tone): array => ['key' => 'ram', 'label' => null, 'points' => [], 'tone' => $tone];
        $lines = [$line(ChartTone::Teal), ...array_fill(0, \count(ChartTone::cases()), $line(null))];

        self::assertSame(
            [ChartTone::Teal, ...\array_slice(ChartTone::cases(), 1), ChartTone::Accent],
            array_column(Chart::of(null, '%', $lines, 0.0, 1.0, [], self::DAY)->lines, 'tone'),
        );
    }

    #[Group('ACMS-UI-0174')]
    public function testLineWithItsOwnAmountNamesItAtEveryPoint(): void
    {
        $line = ['key' => 'ram', 'label' => null, 'points' => [[1500.0, 50.0]], 'shown' => static fn (float $share): StaticMessage => new StaticMessage($share.' of 100')];
        $chart = Chart::of(new StaticMessage('Load'), '%', [['key' => 'disk', 'label' => null, 'points' => [[1000.0, 1.0]]], $line], 1000.0, 1000.0, [], self::DAY);

        self::assertSame([null, '50 of 100'], array_map(static fn (?TranslatableInterface $amount): ?string => $amount instanceof StaticMessage ? $amount->getMessage() : null, $chart->lines[1]['amounts']));
    }

    #[Group('ACMS-UI-0231')]
    public function testTicksGoByTheStepOfTheCalendarInsideTheWindow(): void
    {
        $from = new \DateTimeImmutable('2026-01-15');
        $span = 60.0 * 86400;

        self::assertSame(
            [17.0, 45.0],
            array_map(static fn (array $tick): float => round($tick['share'] * 60), Chart::ticks($from->modify('first day of this month'), (float) $from->getTimestamp(), $span, '+1 month', self::DAY)),
        );
    }

    /** @param array<string, list<array{float, float}>> $lines */
    private static function chart(array $lines, ?float $ceiling = null): Chart
    {
        return Chart::of(
            new StaticMessage('Load'),
            '%',
            array_map(static fn (string $key, array $points): array => ['key' => $key, 'label' => null, 'points' => $points], array_keys($lines), $lines),
            1000.0,
            1000.0,
            [],
            self::DAY,
            $ceiling,
        );
    }
}
