<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Ui\Badged;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum InflowState: string implements Badged
{
    case Paid = 'paid';
    case Acquired = 'acquired';
    case Waiting = 'waiting';
    case Resolved = 'resolved';

    public function label(): TranslatableInterface
    {
        return t('invoices.inflow.'.$this->value);
    }

    public function badge(): string
    {
        return match ($this) {
            self::Paid, self::Acquired => 'success',
            self::Waiting => 'warning',
            self::Resolved => 'secondary',
        };
    }
}
