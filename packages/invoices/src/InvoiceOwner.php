<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Invoices\Entity\Invoice;

interface InvoiceOwner
{
    public function credit(Invoice $invoice): void;

    public function credited(Invoice $invoice): void;
}
