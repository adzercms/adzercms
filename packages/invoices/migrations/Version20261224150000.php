<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224150000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $series = Table::editor()
            ->setUnquotedName('invoice_series')
            ->setColumns(
                Column::editor()->setUnquotedName('prefix')->setTypeName(Types::STRING)->setLength(8)->create(),
                Column::editor()->setUnquotedName('ordinal')->setTypeName(Types::INTEGER)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('prefix')->create())
            ->create();

        foreach ($this->platform->getCreateTablesSQL([$series]) as $sql) {
            $this->addSql($sql);
        }
    }
}
