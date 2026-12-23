<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Tests;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Invoices\Entity\Invoice;
use AdzerCMS\Invoices\InvoiceSubject;
use Doctrine\DBAL\Connection;
use Symfony\Component\Translation\StaticMessage;

final class SubjectFixture implements InvoiceSubject
{
    /** @var list<array{string, ?string, int}> */
    public array $calls = [];

    public function __construct(private readonly Connection $connection)
    {
    }

    public function key(): string
    {
        return 'order';
    }

    public function credit(Invoice $invoice): void
    {
        $this->called('credit', $invoice);
    }

    public function credited(Invoice $invoice): void
    {
        $this->called('credited', $invoice);
    }

    public function cancel(Invoice $invoice): void
    {
        $this->called('cancel', $invoice);
    }

    public function cancelled(Invoice $invoice): void
    {
        $this->called('cancelled', $invoice);
    }

    public function links(array $invoices, Area $area): array
    {
        $links = [];
        foreach ($invoices as $invoice) {
            $links[(int) $invoice->getId()] = ['route' => 'order', 'params' => ['area' => $area->value], 'label' => new StaticMessage($invoice->getPurpose())];
        }

        return $links;
    }

    private function called(string $step, Invoice $invoice): void
    {
        $this->calls[] = [$step, $invoice->getStatus()->value, $this->connection->getTransactionNestingLevel()];
    }
}
