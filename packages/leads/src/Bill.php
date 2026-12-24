<?php

declare(strict_types=1);

namespace AdzerCMS\Leads;

use AdzerCMS\Contracts\Ui\Badged;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum Bill: string implements Badged
{
    case Awaiting = 'awaiting';
    case Paid = 'paid';
    case Refunded = 'refunded';

    public function label(): TranslatableInterface
    {
        return t('leads.bill.'.$this->value);
    }

    public function badge(): string
    {
        return match ($this) {
            self::Awaiting => 'warning',
            self::Paid => 'success',
            self::Refunded => 'secondary',
        };
    }
}
