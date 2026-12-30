<?php

declare(strict_types=1);

namespace AdzerCMS\Leads;

use AdzerCMS\Contracts\Ui\Titled;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Clock\now;
use function Symfony\Component\Translation\t;

enum Slice: string implements Titled
{
    case Fresh = 'new';
    case Work = 'work';
    case Closed = 'closed';
    case Spam = 'spam';
    case Overdue = 'overdue';
    case Today = 'today';
    case Week = 'week';

    public const LISTING = [self::Fresh, self::Work, self::Closed, self::Spam];
    public const WATCH = [self::Fresh, self::Overdue, self::Today, self::Week];

    private const WEEK = 7;

    public function label(): TranslatableInterface
    {
        return t('leads.slice.'.$this->value);
    }

    /** @return list<StageGroup> */
    public function groups(): array
    {
        return match ($this) {
            self::Overdue => array_values(array_filter(StageGroup::cases(), static fn (StageGroup $group): bool => !$group->closed())),
            self::Today, self::Week => array_filter(StageGroup::cases(), static fn (StageGroup $group): bool => StageGroup::Spam !== $group),
            default => array_values(array_filter(StageGroup::cases(), fn (StageGroup $group): bool => $group->slice() === $this)),
        };
    }

    public function since(): ?\DateTimeImmutable
    {
        return match ($this) {
            self::Today => now()->setTime(0, 0),
            self::Week => now()->setTime(0, 0)->modify(\sprintf('-%d days', self::WEEK - 1)),
            default => null,
        };
    }
}
