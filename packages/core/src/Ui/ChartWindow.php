<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Ui;

use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

// ACMS-UI-0250
/** @phpstan-import-type Tick from Chart */
enum ChartWindow: string
{
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';

    public const string MOMENT = 'core.moment.day_time';

    public static function of(string $asked): self
    {
        return self::tryFrom($asked) ?? self::Day;
    }

    public function label(): TranslatableInterface
    {
        return t('core.window.'.$this->value);
    }

    public function seconds(): int
    {
        return 86400 * match ($this) {
            self::Day => 1,
            self::Week => 7,
            self::Month => 30,
        };
    }

    public function step(): int
    {
        return match ($this) {
            self::Day => 300,
            self::Week => 1800,
            self::Month => 7200,
        };
    }

    /** @return list<Tick> */
    public function ticks(float $from, float $span): array
    {
        [$step, $moment] = match ($this) {
            self::Day => ['+2 hours', 'core.moment.time'],
            self::Week => ['+1 day', 'core.moment.day_month'],
            self::Month => ['+3 days', 'core.moment.day_month'],
        };

        return Chart::ticks(now()->setTimestamp((int) $from)->setTime(0, 0), $from, $span, $step, $moment);
    }
}
