<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

/**
 * @phpstan-type Points list<array{float, float}>
 * @phpstan-type Line array{key: string, label: TranslatableInterface|null, points: Points, tone?: ChartTone|null, shown?: \Closure(float): TranslatableInterface}
 * @phpstan-type Drawn array{key: string, label: TranslatableInterface|null, tone: ChartTone, segments: list<Points>, values: list<float|null>, amounts: list<TranslatableInterface|null>}
 * @phpstan-type Tick array{share: float, label: TranslatableInterface}
 */
final readonly class Chart
{
    public const int WIDTH = 600;
    public const int HEIGHT = 120;
    private const float GAP = 1.5;
    private const int MARKS = 4;
    private const array ROUND = [1, 2, 2.5, 5, 10];

    public float $ceiling;

    /**
     * @param list<float>                 $levels
     * @param list<Tick>                  $ticks
     * @param list<TranslatableInterface> $moments
     * @param list<float>                 $shares
     * @param list<Drawn>                 $lines
     */
    private function __construct(
        public ?TranslatableInterface $title,
        public string|TranslatableInterface $unit,
        public float $from,
        public float $span,
        public array $levels,
        public array $ticks,
        public array $moments,
        public array $shares,
        public array $lines,
    ) {
        $this->ceiling = $levels[\count($levels) - 1];
    }

    /**
     * @param list<Line> $lines
     * @param list<Tick> $ticks
     */
    public static function of(?TranslatableInterface $title, string|TranslatableInterface $unit, array $lines, float $from, float $span, array $ticks, string $moment, ?float $ceiling = null): self
    {
        $moments = self::moments($lines);

        return new self(
            $title,
            $unit,
            $from,
            $span,
            null === $ceiling ? self::levels(self::peak($lines)) : self::marks($ceiling / self::MARKS, self::MARKS),
            $ticks,
            array_map(static fn (float $at): TranslatableInterface => t($moment, ['at' => now()->setTimestamp((int) $at)]), $moments),
            array_map(static fn (float $at): float => ($at - $from) / $span, $moments),
            array_map(static fn (array $line, int $place): array => self::drawn($line, $line['tone'] ?? ChartTone::at($place), self::values($line['points'], $moments)), $lines, array_keys($lines)),
        );
    }

    /**
     * @param Line             $line
     * @param list<float|null> $values
     *
     * @return Drawn
     */
    private static function drawn(array $line, ChartTone $tone, array $values): array
    {
        $shown = $line['shown'] ?? null;

        return [
            'key' => $line['key'],
            'label' => $line['label'],
            'tone' => $tone,
            'segments' => self::segments($line['points']),
            'values' => $values,
            'amounts' => null === $shown ? [] : array_map(static fn (?float $value): ?TranslatableInterface => null === $value ? null : $shown($value), $values),
        ];
    }

    /** @param Points $segment */
    public function path(array $segment): string
    {
        $points = array_map(fn (array $point): string => \sprintf(
            '%s,%s',
            round(($point[0] - $this->from) / $this->span * self::WIDTH, 2),
            round(self::HEIGHT - min($point[1], $this->ceiling) / $this->ceiling * self::HEIGHT, 2),
        ), $segment);

        return 'M'.implode(' ', $points).(1 === \count($segment) ? ' h0' : '');
    }

    /** @return list<Tick> */
    public static function ticks(\DateTimeImmutable $start, float $from, float $span, string $step, string $moment): array
    {
        $ticks = [];
        for ($at = $start; $at->getTimestamp() < $from + $span; $at = $at->modify($step)) {
            if ($at->getTimestamp() >= $from) {
                $ticks[] = ['share' => ($at->getTimestamp() - $from) / $span, 'label' => t($moment, ['at' => $at])];
            }
        }

        return $ticks;
    }

    /** @return Points */
    public static function points(mixed $rows): array
    {
        return array_values(array_map(
            static fn (mixed $point): array => \is_array($point) ? [(float) ($point[0] ?? 0), (float) ($point[1] ?? 0)] : [0.0, 0.0],
            \is_array($rows) ? $rows : [],
        ));
    }

    /** @param list<Line> $lines */
    public static function peak(array $lines): float
    {
        $peak = 0.0;
        foreach ($lines as $line) {
            foreach ($line['points'] as $point) {
                $peak = max($peak, $point[1]);
            }
        }

        return $peak;
    }

    /** @return non-empty-list<float> */
    private static function levels(float $peak): array
    {
        if ($peak <= 0.0) {
            return [0.0, 1.0];
        }

        $rough = $peak / self::MARKS;
        $power = 10 ** floor(log10($rough));
        $step = $power * array_find(self::ROUND, static fn (float|int $multiple): bool => $multiple * $power >= $rough);

        return self::marks($step, (int) ceil($peak / $step));
    }

    /** @return non-empty-list<float> */
    private static function marks(float $step, int $count): array
    {
        return array_map(static fn (int $mark): float => $mark * $step, range(0, $count));
    }

    /**
     * @param list<Line> $lines
     *
     * @return list<float>
     */
    private static function moments(array $lines): array
    {
        $moments = [];
        foreach ($lines as $line) {
            foreach ($line['points'] as $point) {
                $moments[(string) $point[0]] = $point[0];
            }
        }
        sort($moments);

        return $moments;
    }

    /**
     * @param Points      $points
     * @param list<float> $moments
     *
     * @return list<float|null>
     */
    private static function values(array $points, array $moments): array
    {
        $values = [];
        foreach ($points as $point) {
            $values[(string) $point[0]] = $point[1];
        }

        return array_map(static fn (float $at): ?float => $values[(string) $at] ?? null, $moments);
    }

    /**
     * @param Points $points
     *
     * @return list<Points>
     */
    private static function segments(array $points): array
    {
        $step = \INF;
        foreach ($points as $at => $point) {
            if ($at > 0) {
                $step = min($step, $point[0] - $points[$at - 1][0]);
            }
        }

        $segments = [];
        $segment = [];
        foreach ($points as $at => $point) {
            if ($at > 0 && $point[0] - $points[$at - 1][0] > $step * self::GAP) {
                $segments[] = $segment;
                $segment = [];
            }
            $segment[] = $point;
        }
        $segments[] = $segment;

        return $segments;
    }
}
