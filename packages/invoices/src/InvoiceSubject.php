<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Invoices\Entity\Invoice;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\Translation\TranslatableInterface;

#[AutoconfigureTag]
interface InvoiceSubject extends InvoiceOwner
{
    public function key(): string;

    public function cancel(Invoice $invoice): void;

    public function cancelled(Invoice $invoice): void;

    /**
     * @param non-empty-list<Invoice> $invoices
     *
     * @return array<int, array{route: string, params: array<string, mixed>, label: TranslatableInterface}>
     */
    public function links(array $invoices, Area $area): array;
}
