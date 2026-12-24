<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Account;

use AdzerCMS\Contracts\Ui\Titled;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum RestrictionTerm: string implements Titled
{
    case Hour = 'hour';
    case Day = 'day';
    case ThreeDays = 'three_days';
    case Week = 'week';
    case Month = 'month';
    case Endless = 'endless';

    public function label(): TranslatableInterface
    {
        return t('core.restriction.term.'.$this->value);
    }

    public function until(\DateTimeImmutable $since): ?\DateTimeImmutable
    {
        return match ($this) {
            self::Hour => $since->modify('+1 hour'),
            self::Day => $since->modify('+1 day'),
            self::ThreeDays => $since->modify('+3 days'),
            self::Week => $since->modify('+1 week'),
            self::Month => $since->modify('+1 month'),
            self::Endless => null,
        };
    }
}
