<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Tests;

use AdzerCMS\Core\Entity\User;
use AdzerCMS\Invoices\Entity\Invoice;
use AdzerCMS\Invoices\InvoiceKeeper;
use AdzerCMS\Organizations\Entity\Organization;
use Doctrine\DBAL\Connection;

final class KeeperFixture implements InvoiceKeeper
{
    public ?string $suggestion = null;
    public bool $refuses = false;
    public bool $reminds = true;

    /** @var list<array{string, bool, int}> */
    public array $calls = [];

    public function __construct(private readonly Connection $connection)
    {
    }

    public function purpose(User $user, Organization $payer): string
    {
        return 'Top-up of account '.$user->getId();
    }

    public function suggested(User $user): ?string
    {
        return $this->suggestion;
    }

    public function reminded(array $payers): array
    {
        return $this->reminds ? $payers : [];
    }

    public function credit(Invoice $invoice): void
    {
        $this->calls[] = ['credit', $invoice->isPaid(), $this->connection->getTransactionNestingLevel()];

        if ($this->refuses) {
            throw new \RuntimeException('Crediting failed');
        }
    }

    public function credited(Invoice $invoice): void
    {
        $this->calls[] = ['credited', $invoice->isPaid(), $this->connection->getTransactionNestingLevel()];
    }
}
