<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Notice\Event;

enum InvoiceEvent: string implements Event
{
    case Issued = 'invoices.event.issued';
    case Paid = 'invoices.event.paid';

    public function key(): string
    {
        return $this->value;
    }

    public function template(): string
    {
        return match ($this) {
            self::Issued => '@Invoices/mail/invoice_issued',
            self::Paid => '@Invoices/mail/invoice_paid',
        };
    }

    public function awaited(): bool
    {
        return true;
    }
}
