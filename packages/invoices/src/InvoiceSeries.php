<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

final readonly class InvoiceSeries
{
    public function __construct(private Connection $connection)
    {
    }

    public function next(string $prefix, int $known): int
    {
        $this->connection->executeStatement(
            'INSERT INTO invoice_series (prefix, ordinal) VALUES (?, ?) '
            .($this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform ? 'ON CONFLICT (prefix) DO UPDATE SET' : 'ON DUPLICATE KEY UPDATE')
            .' ordinal = GREATEST(invoice_series.ordinal + 1, ?)',
            [$prefix, $known + 1, $known + 1],
        );

        return (int) $this->connection->fetchOne('SELECT ordinal FROM invoice_series WHERE prefix = ?', [$prefix]);
    }
}
