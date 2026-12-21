<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Ui\Badged;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

enum InvoiceStatus: string implements Badged
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function label(): TranslatableInterface
    {
        return t('invoices.status.'.$this->value);
    }

    public function badge(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::Paid => 'success',
            self::Cancelled => 'secondary',
        };
    }
}
